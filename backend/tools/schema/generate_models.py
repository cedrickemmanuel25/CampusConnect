"""Génère les modèles Eloquent (app/Models) depuis le même dictionnaire que les migrations.

Les modèles générés contiennent : table, casts, relations belongsTo issues des FK, et le trait
BelongsToInstitution pour les tables locales [L]. Les comportements métier vivent dans app/Domain
(services), jamais dans ces fichiers régénérables.
"""
import re
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
from generate_migrations import load_entries, parse_columns, parse_constraints  # noqa: E402

ROOT = Path(__file__).resolve().parents[2]
SRC = Path(__file__).resolve().parent

# Nom de classe explicite quand le singulier est ambigu ou réservé (class, file, application, ...)
CLASS_NAMES = {
    "institution_users": "Membership", "classes": "ClassGroup", "files": "StoredFile",
    "applications": "JobApplication", "notifications": "UserNotification", "curricula": "Curriculum",
    "faculties": "Faculty", "companies": "Company", "academic_years": "AcademicYear",
    "academic_levels": "AcademicLevel", "events": "CampusEvent", "event_registrations": "EventRegistration",
    "public_content": "PublicContent", "campus_travel_times": "CampusTravelTime",
    "jury_sessions": "JurySession", "role_assignments": "RoleAssignment",
    "central_assignments": "CentralAssignment", "idempotency_keys": "IdempotencyKey",
    "study_contract_units": "StudyContractUnit", "student_completions": "StudentCompletion",
    "campuses": "Campus", "program_campuses": "ProgramCampus", "class_campuses": "ClassCampus",
    "classroom_campuses": "ClassroomCampus",
}
# Modèle cible d'une table référencée
def class_of(table):
    if table in CLASS_NAMES:
        return CLASS_NAMES[table]
    words = table.split("_")
    last = words[-1]
    if last.endswith("ies"):
        last = last[:-3] + "y"
    elif last.endswith(("sses", "ches", "shes", "xes")):
        last = last[:-2]
    elif last.endswith("s"):
        last = last[:-1]
    words[-1] = last
    return "".join(w.capitalize() for w in words)


def camel(s):
    parts = s.split("_")
    return parts[0] + "".join(p.capitalize() for p in parts[1:])


RESERVED = {"request", "query", "attributes", "original", "changes", "connection", "table", "key", "exists"}


def relation_name(col):
    base = col[:-3] if col.endswith("_id") else col
    name = camel(base)
    if name in RESERVED:
        name = camel(base) + "Record"
    return name


def cast_for(c):
    t = c["type"]
    if t == "JSON":
        return "array"
    if t == "DATETIME":
        return "immutable_datetime"
    if t == "DATE":
        return "date:Y-m-d"
    if t == "DECIMAL":
        return f"decimal:{c['b']}"
    if t == "BOOLEAN":
        return "boolean"
    if t in ("INT", "BIGINT"):
        return "integer"
    return None


def main():
    entries = load_entries()
    kinds = dict(l.split() for l in (SRC / "mld_tables.txt").read_text(encoding="ascii").split("\n") if l.strip())
    outdir = ROOT / "app" / "Models"
    generated = []
    for table, kind in kinds.items():
        if table == "users":
            continue
        cols = parse_columns(entries[table][0])
        fks, _, _ = parse_constraints(entries[table][1])
        cls = class_of(table)
        casts = {c["name"]: cast_for(c) for c in cols if cast_for(c) and not c["name"].endswith("_id")
                 and c["name"] not in ("institution_id",)}
        rels, seen = [], set()
        for cols_fk, ref, _ in fks:
            col = cols_fk[-1]
            if col == "institution_id" and kind == "L":
                continue  # fourni par le trait BelongsToInstitution
            name = relation_name(col)
            if name in seen:
                continue
            seen.add(name)
            target = "User" if ref == "users" else class_of(ref)
            rels.append(f"""
    /** {col} → {ref}.id */
    public function {name}(): BelongsTo
    {{
        return $this->belongsTo({target}::class, '{col}');
    }}
""")
        casts_php = "".join(f"\n            '{k}' => '{v}'," for k, v in casts.items())
        trait = "\n    use BelongsToInstitution;\n" if kind == "L" else ""
        uses = ["use App\\Models\\Concerns\\BelongsToInstitution;"] if kind == "L" else []
        uses.append("use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;")
        php = f"""<?php

namespace App\\Models;

{chr(10).join(sorted(set(uses)))}

/**
 * Table {table} [{kind}] — modèle généré depuis le MPD (§13.5) par tools/schema/generate_models.py.
 * Ne pas y placer de logique métier : voir app/Domain.
 */
class {cls} extends BaseModel
{{{trait}
    protected $table = '{table}';

    protected function casts(): array
    {{
        return [{casts_php}
        ];
    }}
{''.join(rels)}}}
"""
        if not rels:
            php = php.replace("use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;\n", "")
        (outdir / f"{cls}.php").write_text(php, encoding="utf-8", newline="\n")
        generated.append((table, cls))
    names = [c for _, c in generated]
    dup = {n for n in names if names.count(n) > 1}
    if dup:
        sys.exit(f"noms de classes en double : {dup}")
    (SRC / "model_map.txt").write_text("\n".join(f"{t} {c}" for t, c in generated) + "\n", encoding="utf-8")
    print(len(generated), "modèles générés")


if __name__ == "__main__":
    main()

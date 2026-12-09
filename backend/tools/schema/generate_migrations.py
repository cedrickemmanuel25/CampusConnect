"""Génère les migrations Laravel depuis le dictionnaire MPD du cahier des charges (§13.5).

Entrée : tools/schema/mpd.txt (extraction du PDF, une entrée par table) et tools/schema/mld_tables.txt
(liste L/G du MLD §13.4). Sortie : database/migrations/2026_12_08_1xxxxx_create_<table>_table.php.

Conventions appliquées (§13.5, §13.6, §13.7) :
- id BIGINT UNSIGNED AUTO_INCREMENT ; created_at / updated_at DATETIME(6) NOT NULL (UTC) ;
- colonnes NOT NULL sauf « ? » ;
- tables locales [L] : FK institution_id, UQ(institution_id,id), FK composites (institution_id, x) ;
- clés étrangères en RESTRICT (objets académiques publiés et historiques).
La table users est gérée à part (migration framework adaptée).
"""
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

# Contraintes CHECK explicitement demandées par le cahier (§13.6 exemple grades ; RG Notation :
# barème strictement positif, poids positifs, score >= 0 ; RG Planification : début < fin).
CHECKS = {
    "grades": ["score IS NULL OR score >= 0"],
    "grade_corrections": ["(old_score IS NULL OR old_score >= 0) AND (new_score IS NULL OR new_score >= 0)"],
    "assessments": ["max_score > 0", "weight > 0", "opens_at IS NULL OR closes_at IS NULL OR opens_at < closes_at"],
    "quiz_questions": ["points >= 0"],
    "quiz_attempts": ["score IS NULL OR score >= 0", "started_at < deadline_at"],
    "quiz_answers": ["score IS NULL OR score >= 0"],
    "schedules": ["starts_at < ends_at"],
    "events": ["starts_at < ends_at"],
    "academic_years": ["starts_on < ends_on"],
    "semesters": ["starts_on < ends_on"],
    "curriculum_subjects": ["credits >= 0", "coefficient > 0"],
    "course_assignments": ["hours >= 0"],
    "campus_travel_times": ["from_campus_id <> to_campus_id"],
    "jury_decisions": ["credits_total >= 0"],
    "jury_unit_results": ["credits_acquired >= 0", "score IS NULL OR score >= 0"],
    "institution_contracts": ["starts_on < ends_on"],
}
SRC = Path(__file__).resolve().parent

TYPE_RE = re.compile(r"^(\w+) : ([A-Z]+)(?:\((\d+)(?:,(\d+))?\))?( UNSIGNED)?( \?)?$")


def load_entries():
    text = (SRC / "mpd.txt").read_text(encoding="utf-8")
    entries = {}
    for block in re.split(r"^## ", text, flags=re.M)[1:]:
        lines = block.splitlines()
        name = lines[0].split(" ")[0]
        cols = lines[1][3:] if len(lines) > 1 else ""
        cons = lines[2][3:] if len(lines) > 2 else ""
        if name in entries and entries[name][0]:
            continue  # doublons d'extraction (exemple SQL illustratif, en-têtes)
        entries[name] = (cols, cons)
    # attendance_records et attendance_justifications partagent un bloc dans le PDF
    cols, cons = entries["attendance_records"]
    c_parts = cols.split(" | ")
    k_parts = cons.split(" | ")
    ci = [i for i, c in enumerate(c_parts) if c.startswith("institution_id :")][1]
    ki = [i for i, k in enumerate(k_parts) if k.startswith("institution_id → institutions.id")][1]
    entries["attendance_records"] = (" | ".join(c_parts[:ci]), " | ".join(k_parts[:ki]))
    entries["attendance_justifications"] = (" | ".join(c_parts[ci:]), " | ".join(k_parts[ki:]))
    # public_institution_profiles : bloc relu dans le texte brut (§13.5, p. 193)
    entries["public_institution_profiles"] = (
        "institution_id : BIGINT UNSIGNED | slug : VARCHAR(150) | description : TEXT | "
        "public_asset_key : VARCHAR(255) ? | status : VARCHAR(24) | revision : INT UNSIGNED | "
        "published_by : BIGINT UNSIGNED ? | published_at : DATETIME(6) ?",
        "institution_id → institutions.id | published_by → users.id | UQ(institution_id) | UQ(slug) | "
        "IDX(status,published_at)",
    )
    return entries


def parse_columns(raw):
    parts = [p.strip() for p in raw.split(" | ") if p.strip()]
    merged = []
    for p in parts:  # « source_enrollment_id : BIGINT » + « UNSIGNED ? »
        if merged and re.match(r"^UNSIGNED( \?)?$", p):
            merged[-1] += " " + p
        else:
            merged.append(p)
    cols = []
    for p in merged:
        m = TYPE_RE.match(p)
        if m:
            name, typ, a, b, unsigned, nullable = m.groups()
            cols.append({"name": name, "type": typ, "a": a, "b": b,
                         "unsigned": bool(unsigned), "nullable": bool(nullable)})
    return cols


def parse_constraints(raw):
    s = " ".join(x.strip() for x in raw.split(" | "))
    fks, uqs, idxs = [], [], []
    for m in re.finditer(r"\(institution_id, (\w+)\)\s*→\s*(\w+)\(institution_id,id\)", s):
        fks.append((["institution_id", m.group(1)], m.group(2), ["institution_id", "id"]))
    for m in re.finditer(r"(?<![\w(,])(\w+) → (\w+)\.id", s):
        fks.append(([m.group(1)], m.group(2), ["id"]))
    for m in re.finditer(r"UQ\(([\w,]+)\)", s):
        uqs.append(m.group(1).split(","))
    for m in re.finditer(r"IDX\(([\w,]+)\)", s):
        idxs.append(m.group(1).split(","))
    return fks, uqs, idxs


def php_column(c):
    n, t, a, b = c["name"], c["type"], c["a"], c["b"]
    if t == "BIGINT":
        expr = f"$table->unsignedBigInteger('{n}')" if c["unsigned"] else f"$table->bigInteger('{n}')"
    elif t == "INT":
        expr = f"$table->unsignedInteger('{n}')" if c["unsigned"] else f"$table->integer('{n}')"
    elif t == "VARCHAR":
        expr = f"$table->string('{n}', {a})"
    elif t == "CHAR":
        expr = f"$table->char('{n}', {a})"
    elif t == "TEXT":
        expr = f"$table->text('{n}')"
    elif t == "JSON":
        expr = f"$table->json('{n}')"
    elif t == "DATE":
        expr = f"$table->date('{n}')"
    elif t == "DATETIME":
        expr = f"$table->dateTime('{n}', {a or 0})"
    elif t == "DECIMAL":
        expr = f"$table->decimal('{n}', {a}, {b})"
    elif t == "BOOLEAN":
        expr = f"$table->boolean('{n}')"
    else:
        raise ValueError(f"type inconnu {t} ({n})")
    if c["nullable"]:
        expr += "->nullable()"
    return expr + ";"


def main():
    entries = load_entries()
    kinds = dict(l.split() for l in (SRC / "mld_tables.txt").read_text(encoding="ascii").split("\n") if l.strip())
    order_ref = list(kinds)
    tables = {}
    for name in kinds:
        if name == "users":
            continue
        if name not in entries:
            sys.exit(f"table absente du MPD : {name}")
        cols = parse_columns(entries[name][0])
        fks, uqs, idxs = parse_constraints(entries[name][1])
        if not cols:
            sys.exit(f"aucune colonne : {name}")
        colnames = {c["name"] for c in cols}
        for f in fks:
            missing = [x for x in f[0] if x not in colnames]
            if missing:
                sys.exit(f"{name}: FK sur colonne inconnue {missing}")
        if kinds[name] == "L":
            if "institution_id" not in colnames:
                sys.exit(f"{name}: table locale sans institution_id")
            if ["institution_id", "id"] not in uqs:
                uqs.insert(0, ["institution_id", "id"])
            if not any(f[0] == ["institution_id"] for f in fks):
                fks.insert(0, (["institution_id"], "institutions", ["id"]))
        tables[name] = {"cols": cols, "fks": fks, "uqs": uqs, "idxs": idxs, "kind": kinds[name]}

    # tri topologique (les références à soi-même sont créées dans la même table)
    done, ordered = {"users"}, []
    pending = [t for t in order_ref if t in tables]
    while pending:
        progressed = False
        for t in list(pending):
            deps = {f[1] for f in tables[t]["fks"] if f[1] != t}
            if deps <= done:
                ordered.append(t); done.add(t); pending.remove(t); progressed = True
        if not progressed:
            sys.exit(f"cycle de dépendances : {pending}")

    outdir = ROOT / "database" / "migrations"
    for old in outdir.glob("2026_12_08_1*_create_*_table.php"):
        old.unlink()
    for i, t in enumerate(ordered, start=1):
        spec = tables[t]
        body = []
        body.append("$table->id();")
        for c in spec["cols"]:
            body.append(php_column(c))
        body.append("$table->dateTime('created_at', 6);")
        body.append("$table->dateTime('updated_at', 6);")
        for n, cols in enumerate(spec["uqs"], start=1):
            body.append(f"$table->unique([{', '.join(repr(x) for x in cols)}], '{t}_uq{n}');".replace('"', "'"))
        for n, cols in enumerate(spec["idxs"], start=1):
            body.append(f"$table->index([{', '.join(repr(x) for x in cols)}], '{t}_idx{n}');".replace('"', "'"))
        for n, (cols, ref, refcols) in enumerate(spec["fks"], start=1):
            body.append(
                f"$table->foreign([{', '.join(repr(x) for x in cols)}], '{t}_fk{n}')"
                f"->references([{', '.join(repr(x) for x in refcols)}])->on('{ref}')"
                "->restrictOnDelete()->restrictOnUpdate();".replace('"', "'"))
        inner = "\n            ".join(body)
        checks = "".join(
            f"\n        DB::statement('ALTER TABLE {t} ADD CONSTRAINT {t}_chk{n} CHECK ({expr})');"
            for n, expr in enumerate(CHECKS.get(t, []), start=1))
        php = f"""<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

/**
 * Table {t} [{spec['kind']}] — générée depuis le MPD du cahier des charges (§13.5).
 * Ne pas modifier à la main : éditer tools/schema/ puis relancer le générateur.
 */
return new class extends Migration
{{
    public function up(): void
    {{
        Schema::create('{t}', function (Blueprint $table): void {{
            {inner}
        }});{checks}
    }}

    public function down(): void
    {{
        Schema::dropIfExists('{t}');
    }}
}};
"""
        (outdir / f"2026_12_08_1{i:05d}_create_{t}_table.php").write_text(php, encoding="utf-8", newline="\n")
    print(f"{len(ordered)} migrations générées")
    stats = {k: sum(1 for t in tables.values() if t['kind'] == k) for k in 'LG'}
    print("locales:", stats["L"], "globales:", stats["G"],
          "FK:", sum(len(t["fks"]) for t in tables.values()),
          "UQ:", sum(len(t["uqs"]) for t in tables.values()),
          "IDX:", sum(len(t["idxs"]) for t in tables.values()))


if __name__ == "__main__":
    main()

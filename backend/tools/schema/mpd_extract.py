import sys, re
import pymupdf

pdf, out = sys.argv[1], sys.argv[2]
KNOWN = {l.split()[0] for l in open(sys.argv[3], encoding='ascii') if l.strip()}
doc = pymupdf.open(pdf)
tables = []
for pno in range(181, 202):
    page = doc[pno]
    words = page.get_text("words")
    hdr = [w for w in words if w[4] == "Colonnes"]
    fk = [w for w in words if w[4] == "FK"]
    if not hdr or not fk:
        continue
    for h in hdr:
        x2, x3, ytop = h[0] - 5, [f for f in fk if abs(f[1] - h[1]) < 2][0][0] - 5, h[3]
        # section end: next header below or page end
        nexts = [o[1] for o in hdr if o[1] > h[1] + 1]
        ybot = min(nexts) if nexts else 10_000
        ws = [w for w in words if ytop < w[1] < ybot and not w[4].startswith("Projet") ]
        ws = [w for w in ws if w[1] < page.rect.height - 40]
        starts = sorted([w for w in ws if w[0] < x2 and w[4] in KNOWN], key=lambda w: w[1])
        if not starts:
            continue
        for i, s in enumerate(starts):
            y0 = s[1] - 1
            y1 = starts[i + 1][1] - 1 if i + 1 < len(starts) else ybot
            def lines(xmin, xmax):
                sel = sorted([w for w in ws if xmin <= w[0] < xmax and y0 <= w[1] < y1], key=lambda w: (round(w[1]), w[0]))
                out, cur, cy = [], [], None
                for w in sel:
                    if cy is None or abs(w[1] - cy) > 3:
                        if cur: out.append(" ".join(cur))
                        cur, cy = [w[4]], w[1]
                    else:
                        cur.append(w[4])
                if cur: out.append(" ".join(cur))
                return out
            role = [l for l in lines(0, x2) if l != s[4]]
            tables.append((s[4], " ".join(role), pno + 1, lines(x2, x3), lines(x3, 10_000)))

# merge continuation of same table across pages (same name twice in a row)
with open(out, "w", encoding="utf-8") as f:
    for name, role, pg, cols, cons in tables:
        # join wrapped constraint lines (e.g. "IDX(a,b,c" + "d)")
        merged = []
        for c in cons:
            if merged and merged[-1].count("(") > merged[-1].count(")"):
                merged[-1] += c
            else:
                merged.append(c)
        f.write(f"## {name} — {role} (p{pg})\nC: " + " | ".join(cols) + "\nK: " + " | ".join(merged) + "\n")
print(len(tables), "tables")

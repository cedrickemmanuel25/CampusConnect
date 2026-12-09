import sys, re
import pymupdf

pdf, out = sys.argv[1], sys.argv[2]
doc = pymupdf.open(pdf)
rows, section = [], None
for pno in range(76, 91):  # pages 77..91
    page = doc[pno]
    words = page.get_text("words")
    H = page.rect.height
    words = [w for w in words if 40 < w[1] < H - 40]
    # column boundaries from header words
    ent = [w for w in words if w[4] == "Entrées"]
    suc = [w for w in words if w[4] == "Succès"]
    if not ent or not suc:
        continue
    x2 = min(w[0] for w in ent) - 4
    x3 = min(w[0] for w in suc) - 4
    # section titles: "XXX -- routes et contrats"
    lines = {}
    for w in words:
        lines.setdefault(round(w[1]), []).append(w)
    titles = []
    for y, ws in lines.items():
        txt = " ".join(x[4] for x in sorted(ws, key=lambda x: x[0]))
        m = re.match(r"^([A-ZÉ]+) -- routes et contrats", txt)
        if m:
            titles.append((y, m.group(1)))
    starts = sorted([w for w in words if w[0] < x2 and re.match(r"^F-[A-Z]+-\d+$", w[4])], key=lambda w: w[1])
    for i, s in enumerate(starts):
        y0 = s[1] - 1
        y1 = starts[i + 1][1] - 1 if i + 1 < len(starts) else H
        nt = [t for t in titles if y0 < t[0] < y1]
        if nt:
            y1 = min(y1, nt[0][0] - 1)
        sec = [t for t in titles if t[0] < y0]
        if sec:
            section = sorted(sec)[-1][1]
        def col(xa, xb):
            sel = sorted([w for w in words if xa <= w[0] < xb and y0 <= w[1] < y1], key=lambda w: (round(w[1]), w[0]))
            return " ".join(w[4] for w in sel)
        c1 = col(0, x2)
        m = re.match(r"^(F-[A-Z]+-\d+)\s+(GET|POST|PUT|PATCH|DELETE)\s+(.*)$", c1)
        if m:
            req, verb, path = m.group(1), m.group(2), m.group(3).replace(" ", "")
        else:
            req, verb, path = s[4], "?", c1
        rows.append((section, req, verb, path, col(x2, x3), col(x3, 10_000), pno + 1))

with open(out, "w", encoding="utf-8") as f:
    for r in rows:
        f.write(f"[{r[0]}] {r[1]} {r[2]} {r[3]}\n    in: {r[4]}\n    ok: {r[5]}\n")
print(len(rows), "operations")

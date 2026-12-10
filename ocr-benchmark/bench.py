#!/usr/bin/env python3
"""
Compara motores OCR nas imagens de ./images.

Uso:
  python bench.py --engines tesseract tesseract_prep
  python bench.py --engines tesseract tesseract_prep easyocr paddleocr google

Métricas por campo esperado (nome, número, data de nascimento, filiação):
  exacto   = o valor aparece no texto reconhecido sem nenhum erro (ignorando maiúsculas, acentos e espaços)
  aprox.   = o valor aparece com semelhança >= 85 % (útil: o utilizador só precisa de corrigir 1-2 letras)
Também regista o tempo por imagem.

Motores:
  tesseract       Tesseract (CLI), idioma português, sem pré-processamento
  tesseract_prep  Tesseract com pré-processamento (cinzento, ampliação, binarização adaptativa)
  tesseract_deskew Tesseract com detecção do cartão, correcção de inclinação e realce de contraste/nitidez
  easyocr         EasyOCR (pip install easyocr)               -- opcional, pesado
  paddleocr       PaddleOCR (pip install paddleocr paddlepaddle) -- opcional, pesado
  google          Google Cloud Vision (pip install google-cloud-vision; variável GOOGLE_APPLICATION_CREDENTIALS)
"""
import argparse
import csv
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile
import time
import unicodedata
from collections import defaultdict
from difflib import SequenceMatcher
from pathlib import Path

HERE = Path(__file__).parent
IMAGES = HERE / "images"


def norm(s: str) -> str:
    s = unicodedata.normalize("NFKD", s).encode("ascii", "ignore").decode()
    return re.sub(r"[^a-z0-9]", "", s.lower())


def best_ratio(expected: str, text: str) -> float:
    e, t = norm(expected), norm(text)
    if not e or not t:
        return 0.0
    if e in t:
        return 1.0
    n, best = len(e), 0.0
    for size in {max(1, n - 1), n, n + 1}:
        for i in range(0, max(1, len(t) - size + 1)):
            r = SequenceMatcher(None, e, t[i:i + size]).ratio()
            if r > best:
                best = r
    return best


# ---------------- motores ----------------
def prep(path: Path) -> Path:
    import cv2
    img = cv2.imread(str(path))
    g = cv2.cvtColor(img, cv2.COLOR_BGR2GRAY)
    h, w = g.shape
    scale = 1800 / max(h, w)
    if scale > 1:
        g = cv2.resize(g, None, fx=scale, fy=scale, interpolation=cv2.INTER_CUBIC)
    g = cv2.fastNlMeansDenoising(g, None, 12, 7, 21)
    g = cv2.adaptiveThreshold(g, 255, cv2.ADAPTIVE_THRESH_GAUSSIAN_C, cv2.THRESH_BINARY, 41, 15)
    out = Path(tempfile.mkdtemp()) / "p.png"
    cv2.imwrite(str(out), g)
    return out


def order_points(pts):
    import numpy as np
    pts = np.array(pts, dtype="float32")
    s, d = pts.sum(axis=1), np.diff(pts, axis=1).ravel()
    return np.array([pts[s.argmin()], pts[d.argmin()], pts[s.argmax()], pts[d.argmax()]], dtype="float32")


def prep_deskew(path: Path) -> Path:
    """Detecta o cartão, corrige a inclinação/perspectiva, realça o contraste e a nitidez (sem binarizar)."""
    import cv2
    import numpy as np
    img = cv2.imread(str(path))
    g0 = cv2.cvtColor(img, cv2.COLOR_BGR2GRAY)
    edges = cv2.Canny(cv2.GaussianBlur(g0, (5, 5), 0), 40, 120)
    edges = cv2.dilate(edges, None, iterations=2)
    cnts, _ = cv2.findContours(edges, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_SIMPLE)
    out = img
    if cnts:
        c = max(cnts, key=cv2.contourArea)
        if cv2.contourArea(c) > 0.2 * img.shape[0] * img.shape[1]:
            box = order_points(cv2.boxPoints(cv2.minAreaRect(c)))
            w = np.linalg.norm(box[1] - box[0])
            h = np.linalg.norm(box[3] - box[0])
            if h > w:                       # garante orientação horizontal
                box = np.array([box[3], box[0], box[1], box[2]], dtype="float32")
            dst = np.array([[0, 0], [1799, 0], [1799, 1134], [0, 1134]], dtype="float32")
            out = cv2.warpPerspective(img, cv2.getPerspectiveTransform(box, dst), (1800, 1135), flags=cv2.INTER_CUBIC)
    if out is img:
        sc = 1800 / max(img.shape[:2])
        out = cv2.resize(img, None, fx=sc, fy=sc, interpolation=cv2.INTER_CUBIC) if sc > 1 else img
    g = cv2.cvtColor(out, cv2.COLOR_BGR2GRAY)
    g = cv2.createCLAHE(clipLimit=2.5, tileGridSize=(8, 8)).apply(g)
    blur = cv2.GaussianBlur(g, (0, 0), 3)
    g = cv2.addWeighted(g, 1.8, blur, -0.8, 0)          # máscara de nitidez
    dst_path = Path(tempfile.mkdtemp()) / "d.png"
    cv2.imwrite(str(dst_path), g)
    return dst_path


def run_tesseract(path: Path, preprocess=False, deskew=False) -> str:
    exe = shutil.which("tesseract") or r"C:\Program Files\Tesseract-OCR\tesseract.exe"
    src = prep_deskew(path) if deskew else (prep(path) if preprocess else path)
    env = os.environ.copy()
    if (HERE / "tessdata").exists():
        env["TESSDATA_PREFIX"] = str(HERE / "tessdata")
    res = subprocess.run([exe, str(src), "stdout", "-l", "por", "--oem", "1", "--psm", "11"],
                         capture_output=True, text=True, env=env, timeout=120)
    return res.stdout


_easy = None


def run_easyocr(path: Path) -> str:
    global _easy
    import easyocr
    _easy = _easy or easyocr.Reader(["pt"], gpu=False)
    return "\n".join(t for _, t, _ in _easy.readtext(str(path)))


_paddle = None


def run_paddleocr(path: Path) -> str:
    global _paddle
    from paddleocr import PaddleOCR
    _paddle = _paddle or PaddleOCR(lang="pt", use_angle_cls=True)
    result = _paddle.ocr(str(path))
    lines = []
    for page in result or []:
        if isinstance(page, dict):                       # PaddleOCR 3.x
            lines += page.get("rec_texts", [])
        else:                                            # PaddleOCR 2.x
            lines += [item[1][0] for item in page or []]
    return "\n".join(lines)


def run_google(path: Path) -> str:
    from google.cloud import vision
    client = vision.ImageAnnotatorClient()
    resp = client.document_text_detection(image=vision.Image(content=path.read_bytes()))
    if resp.error.message:
        raise RuntimeError(resp.error.message)
    return resp.full_text_annotation.text


ENGINES = {
    "tesseract": lambda p: run_tesseract(p, False),
    "tesseract_prep": lambda p: run_tesseract(p, True),
    "tesseract_deskew": lambda p: run_tesseract(p, False, True),
    "easyocr": run_easyocr,
    "paddleocr": run_paddleocr,
    "google": run_google,
}


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--engines", nargs="+", default=["tesseract", "tesseract_prep"])
    ap.add_argument("--images", default=str(IMAGES))
    args = ap.parse_args()

    folder = Path(args.images)
    gt = json.loads((folder / "ground_truth.json").read_text(encoding="utf-8"))
    rows = []

    for engine in args.engines:
        fn = ENGINES[engine]
        print(f"\n== {engine} ==")
        for name, meta in sorted(gt.items()):
            t0 = time.perf_counter()
            try:
                text, err = fn(folder / name), ""
            except Exception as exc:  # noqa: BLE001
                text, err = "", str(exc)[:120]
            secs = time.perf_counter() - t0
            for field, expected in meta["fields"].items():
                r = best_ratio(expected, text)
                rows.append({"engine": engine, "image": name, "scenario": meta["scenario"], "document": meta["document"],
                             "field": field, "exact": int(r == 1.0), "approx": int(r >= 0.85), "ratio": round(r, 3),
                             "seconds": round(secs, 2), "error": err})
            print(f"  {name:55s} {secs:5.1f}s {err}")

    with open(HERE / "results.csv", "w", newline="", encoding="utf-8") as f:
        w = csv.DictWriter(f, fieldnames=list(rows[0].keys()))
        w.writeheader()
        w.writerows(rows)

    summary(rows, args.engines)


def pct(vals):
    return f"{100 * sum(vals) / len(vals):5.1f}%" if vals else "   -  "


def summary(rows, engines):
    scenarios = list(dict.fromkeys(r["scenario"] for r in rows))
    lines = ["# Resultados do benchmark OCR", "",
             "Cada célula: campos recuperados exactos / aproximados (>= 85 % de semelhança).", ""]
    lines.append("| Cenário | " + " | ".join(engines) + " |")
    lines.append("|---|" + "---|" * len(engines))
    for s in scenarios:
        cells = []
        for e in engines:
            sel = [r for r in rows if r["engine"] == e and r["scenario"] == s]
            cells.append(f"{pct([r['exact'] for r in sel])} / {pct([r['approx'] for r in sel])}")
        lines.append(f"| {s} | " + " | ".join(cells) + " |")
    cells = []
    for e in engines:
        sel = [r for r in rows if r["engine"] == e]
        cells.append(f"**{pct([r['exact'] for r in sel])} / {pct([r['approx'] for r in sel])}**")
    lines.append("| **TOTAL** | " + " | ".join(cells) + " |")

    lines += ["", "## Por campo (aproximado)", "", "| Campo | " + " | ".join(engines) + " |", "|---|" + "---|" * len(engines)]
    for field in dict.fromkeys(r["field"] for r in rows):
        lines.append(f"| {field} | " + " | ".join(
            pct([r["approx"] for r in rows if r["engine"] == e and r["field"] == field]) for e in engines) + " |")

    lines += ["", "## Tempo médio por imagem", "", "| Motor | segundos |", "|---|---|"]
    for e in engines:
        per_image = defaultdict(float)
        for r in rows:
            if r["engine"] == e:
                per_image[r["image"]] = r["seconds"]
        vals = list(per_image.values())
        lines.append(f"| {e} | {sum(vals) / len(vals):.2f} |")

    errors = {(r["engine"], r["error"]) for r in rows if r["error"]}
    if errors:
        lines += ["", "## Erros", ""] + [f"- {e}: {m}" for e, m in sorted(errors)]

    text = "\n".join(lines)
    (HERE / "summary.md").write_text(text, encoding="utf-8")
    print("\n" + text)


if __name__ == "__main__":
    sys.exit(main())

#!/usr/bin/env python3
"""
Gera imagens FICTÍCIAS de documentos de identificação (nomes e números inventados) em vários
cenários de qualidade, mais um ficheiro ground_truth.json com os valores esperados.
Não usa dados pessoais reais. Serve apenas para comparar motores OCR de forma repetível.

Uso:  python generate.py            (cria a pasta ./images)
"""
import json
import random
from pathlib import Path

import numpy as np
from PIL import Image, ImageDraw, ImageEnhance, ImageFilter, ImageFont

random.seed(7)
np.random.seed(7)

OUT = Path(__file__).parent / "images"
OUT.mkdir(exist_ok=True)

FONT_DIRS = [
    "/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf",
    "/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf",
    "C:/Windows/Fonts/arial.ttf",
    "/Library/Fonts/Arial.ttf",
]
BOLD_DIRS = [
    "/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf",
    "/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf",
    "C:/Windows/Fonts/arialbd.ttf",
    "/Library/Fonts/Arial Bold.ttf",
]


def font(paths, size):
    for p in paths:
        if Path(p).exists():
            return ImageFont.truetype(p, size)
    return ImageFont.load_default()


# Identidades inventadas
PEOPLE = [
    {"nome": "Teresa Domingas Mukuaxi", "numero": "004872913LA042", "data_nascimento": "12/03/1991",
     "filiacao": "Alberto Mukuaxi e Joana Ndala"},
    {"nome": "Carlos Eduardo Quissanga", "numero": "009315207BE018", "data_nascimento": "30/11/1985",
     "filiacao": "Manuel Quissanga e Rosa Capita"},
]

LAYOUTS = {
    "bilhete_identidade": {
        "title": "REPÚBLICA DE ANGOLA",
        "subtitle": "BILHETE DE IDENTIDADE",
        "rows": [("NOME", "nome"), ("N.º", "numero"), ("NASCIMENTO", "data_nascimento"), ("FILIAÇÃO", "filiacao")],
        "bg": (214, 226, 238),
    },
    "carta_conducao": {
        "title": "REPÚBLICA DE ANGOLA",
        "subtitle": "CARTA DE CONDUÇÃO",
        "rows": [("NOME", "nome"), ("N.º", "numero"), ("DATA NASC.", "data_nascimento"), ("CATEGORIA", "categoria")],
        "bg": (238, 226, 210),
    },
}


def draw_card(layout, person):
    W, H = 1000, 630
    img = Image.new("RGB", (W, H), layout["bg"])
    d = ImageDraw.Draw(img)
    # fundo de segurança simples (linhas finas)
    for i in range(0, W, 14):
        d.line([(i, 0), (i - 200, H)], fill=tuple(max(0, c - 14) for c in layout["bg"]), width=1)
    d.rectangle([14, 14, W - 14, H - 14], outline=(60, 60, 70), width=3)
    d.text((W // 2, 50), layout["title"], font=font(BOLD_DIRS, 34), fill=(20, 20, 30), anchor="mm")
    d.text((W // 2, 100), layout["subtitle"], font=font(BOLD_DIRS, 28), fill=(20, 20, 30), anchor="mm")
    # espaço da fotografia
    d.rectangle([50, 160, 290, 460], fill=(150, 150, 155), outline=(40, 40, 40), width=2)
    d.text((170, 310), "FOTO", font=font(BOLD_DIRS, 30), fill=(90, 90, 95), anchor="mm")
    y = 170
    values = dict(person)
    values["categoria"] = "B"
    for label, key in layout["rows"]:
        d.text((330, y), label, font=font(FONT_DIRS, 20), fill=(70, 70, 80))
        d.text((330, y + 26), str(values[key]), font=font(BOLD_DIRS, 34), fill=(10, 10, 15))
        y += 92
    d.text((50, 560), "VÁLIDO ATÉ 2031", font=font(FONT_DIRS, 22), fill=(60, 60, 70))
    return img


def noise(img, sigma):
    a = np.asarray(img).astype(np.float32)
    a += np.random.normal(0, sigma, a.shape)
    return Image.fromarray(np.clip(a, 0, 255).astype(np.uint8))


def on_table(img, angle):
    bg = Image.new("RGB", (img.width + 260, img.height + 260), (96, 82, 70))
    rot = img.rotate(angle, expand=True, resample=Image.BICUBIC, fillcolor=(96, 82, 70))
    bg.paste(rot, ((bg.width - rot.width) // 2, (bg.height - rot.height) // 2))
    return bg


SCENARIOS = {
    "nitida": lambda im: im,
    "desfocada": lambda im: im.filter(ImageFilter.GaussianBlur(3.2)),
    "inclinada": lambda im: on_table(im, 11),
    "pouca_luz": lambda im: noise(ImageEnhance.Brightness(im).enhance(0.32), 10),
    "ruido": lambda im: noise(im, 38),
    "baixa_resolucao": lambda im: im.resize((400, 252), Image.BILINEAR),
}


def damaged(im):
    im = im.copy()
    d = ImageDraw.Draw(im)
    w, h = im.size
    d.rectangle([int(w * .33), int(h * .42), int(w * .70), int(h * .50)], fill=(235, 235, 235))  # zona apagada
    for _ in range(9):
        x = random.randint(0, w)
        d.line([(x, 0), (x + random.randint(-120, 120), h)], fill=(240, 240, 240), width=random.randint(2, 5))
    return im


SCENARIOS["danificado"] = damaged


def main():
    gt = {}
    for lname, layout in LAYOUTS.items():
        for pi, person in enumerate(PEOPLE):
            base = draw_card(layout, person)
            for sname, fn in SCENARIOS.items():
                name = f"{lname}_p{pi + 1}_{sname}.jpg"
                img = fn(base)
                q = 28 if sname == "baixa_resolucao" else 90
                img.save(OUT / name, quality=q)
                expected = {k: v for k, v in person.items() if k in dict(layout["rows"]).values()}
                gt[name] = {"scenario": sname, "document": lname, "fields": expected}
    (OUT / "ground_truth.json").write_text(json.dumps(gt, ensure_ascii=False, indent=2), encoding="utf-8")
    print(f"{len(gt)} imagens geradas em {OUT}")


if __name__ == "__main__":
    main()

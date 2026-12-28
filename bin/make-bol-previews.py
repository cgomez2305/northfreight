#!/usr/bin/env python3
"""Imágenes de la página del BOL a partir del PDF real (herramienta de desarrollo, no corre en el servidor).
bol-template-blank: el PDF tal cual. bol-template-example: el mismo PDF relleno con datos FICTICIOS y la marca EXAMPLE.
Requiere pypdf, Pillow y pdftoppm. Repetir después de bin/make-bol.py:  python3 bin/make-bol-previews.py"""
import os, re, subprocess, tempfile
from pypdf import PdfReader, PdfWriter
from PIL import Image, ImageDraw, ImageFont

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
PDF = ROOT + '/assets/downloads/bol-template.pdf'
OUT = ROOT + '/assets/img/'
TEXT = {
    'bol': 'EX-1001', 'pro': 'EX-2002', 'date': '01/15/2027',
    'ship_name': 'Example Foods Inc.', 'ship_addr': '100 Example Street', 'ship_city': 'Dallas', 'ship_state': 'TX', 'ship_zip': '00000', 'ship_contact': 'Shipping office, 555-0100',
    'cons_name': 'Sample Grocery Warehouse', 'cons_addr': '200 Sample Avenue, Dock 12', 'cons_city': 'Atlanta', 'cons_state': 'GA', 'cons_zip': '00000', 'cons_contact': 'Receiving, 555-0101',
    'car_name': 'Your Trucking LLC', 'car_mc': 'Your MC', 'car_dot': 'Your USDOT', 'car_driver': 'Driver name', 'car_truck': '101', 'car_trailer': '5301', 'car_seal': 'SEAL-0001',
    'ref_po': 'PO-3003', 'ref_load': 'LOAD-4004', 'ref_pu': 'PU-5005', 'ref_dl': 'DL-6006', 'ref_apt_pu': '01/15/2027 08:00', 'ref_apt_dl': '01/17/2027 08:00',
    'billto': 'Example Brokerage LLC', 'billto_addr': '300 Example Road, 555-0102',
    'hu_qty1': '12', 'hu_type1': 'Pallets', 'pieces1': '576', 'desc1': 'Canned vegetables, cases', 'weight1': '19,200',
    'hu_qty2': '8', 'hu_type2': 'Pallets', 'pieces2': '384', 'desc2': 'Pasta sauce in jars, cases (fragile)', 'weight2': '12,800',
    'total_pieces': '960', 'total_weight': '32,000',
    'instructions': 'Delivery by appointment only. Do not double stack.',
    'pu_date': '01/15/2027', 'pu_time_in': '07:50', 'pu_time_out': '09:35', 'dl_date': '01/17/2027', 'dl_time_in': '07:45', 'dl_time_out': '10:20',
    'shipper_name': 'Shipper name', 'shipper_date': '01/15/2027', 'shipper_time': '09:30', 'driver_name': 'Driver name', 'driver_date': '01/15/2027', 'driver_time': '09:32',
    'receiver_name': 'Receiver name', 'receiver_date': '01/17/2027', 'receiver_time': '10:15',
    'osd': '958 of 960 cases received. 2 cases of sauce damaged.',
}
CHECK = {'third', 'appt', 'lumper', 'exceptions'}


def fill(dst):
    w = PdfWriter(clone_from=PdfReader(PDF))
    vals = {}
    for name in w.get_fields():
        key = re.sub(r'_\d+$', '', name)
        if key in TEXT:
            vals[name] = TEXT[key]
        elif key in CHECK:
            f = next(a.get_object() for a in w.pages[0]['/Annots'] if a.get_object().get('/T') == name)
            vals[name] = next(k for k in f['/AP']['/N'] if k != '/Off')
    missing = (set(TEXT) | CHECK) - {re.sub(r'_\d+$', '', n) for n in vals}
    assert not missing, missing
    w.update_page_form_field_values(w.pages[0], vals, auto_regenerate=False)
    w.write(dst)


def render(pdf, base, stamp):
    with tempfile.TemporaryDirectory() as t:
        subprocess.run(['pdftoppm', '-r', '200', '-png', '-singlefile', pdf, t + '/p'], check=True)
        im = Image.open(t + '/p.png').convert('RGB')
    if stamp:
        lay = Image.new('RGBA', im.size, (0, 0, 0, 0))
        f = ImageFont.truetype('/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf', 250)
        ImageDraw.Draw(lay).text((im.width / 2, im.height / 2), 'EXAMPLE', font=f, fill=(6, 176, 212, 46), anchor='mm')
        im = Image.alpha_composite(im.convert('RGBA'), lay.rotate(35)).convert('RGB')
    for wd in (480, 640, 1024, 1600):
        im.resize((wd, round(wd * im.height / im.width)), Image.LANCZOS).save(f'{OUT}{base}-{wd}.webp', quality=82, method=6)


render(PDF, 'bol-template-blank', False)
with tempfile.TemporaryDirectory() as d:
    fill(d + '/ex.pdf')
    render(d + '/ex.pdf', 'bol-template-example', True)

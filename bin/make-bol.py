#!/usr/bin/env python3
"""
Genera assets/downloads/bol-template.pdf (PDF rellenable, AcroForm) y assets/downloads/bol-template.docx (Word editable).
Herramienta de desarrollo (no corre en el servidor): `python3 bin/make-bol.py` desde la raíz del repo; requiere reportlab y python-docx.
Una sola página Letter, bill of lading "straight" (no negociable). Los campos coinciden con lo que promete templates/pages/doc-bol.php.
Texto en inglés, sin guiones largos (CLAUDE.md §8.2).
"""
import os
import sys

from reportlab.lib.pagesizes import letter
from reportlab.lib.colors import Color, HexColor
from reportlab.pdfgen import canvas

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
OUT = os.path.join(ROOT, "assets", "downloads")

NAVY = HexColor("#04132A")
CYAN = HexColor("#0891B2")      # cian algo más profundo que el de marca para que imprima con contraste
INK = HexColor("#1B2733")
MUTED = HexColor("#5B6B7B")
LINE = HexColor("#9FB0C0")
FILL = HexColor("#EAF0F5")
WHITE = HexColor("#FFFFFF")

W, H = letter
M = 30
CW = W - 2 * M          # 552
ROW = 19.5                # alto de una fila de campo
GAP = 5

TITLE = "BILL OF LADING"
SUB = "Straight bill of lading, not negotiable"
FOOT = ("Free template from NorthStar Freight Solutions LLC  |  northstarfreightsolutions.us  |  "
        "General template, not legal advice. Check it against what your shippers, brokers and receivers require.")
STATEMENT = ("Received the freight described above in apparent good order, except as noted. Terms and conditions are those agreed "
             "between the parties in the rate confirmation or transportation contract. The signatures below confirm the count "
             "and condition at pickup and at delivery.")


# ---------------------------------------------------------------- PDF
class Form:
    def __init__(self, path):
        self.c = canvas.Canvas(path, pagesize=letter)
        self.c.setTitle("Bill of Lading template")
        self.c.setAuthor("NorthStar Freight Solutions LLC")
        self.c.setSubject("Free fillable bill of lading (straight BOL) template")
        self.c.setCreator("northstarfreightsolutions.us")
        self.f = self.c.acroForm
        self.y = H - M          # cursor: borde superior del siguiente bloque
        self.n = 0

    def name(self, key):
        self.n += 1
        return f"{key}_{self.n}"

    # campo de texto: celda con etiqueta chica arriba y el campo debajo
    def cell(self, x, top, w, h, label, key, multiline=False, value=""):
        c = self.c
        c.setStrokeColor(LINE)
        c.setLineWidth(0.6)
        c.rect(x, top - h, w, h, stroke=1, fill=0)
        c.setFillColor(MUTED)
        c.setFont("Helvetica", 5.8)
        c.drawString(x + 3, top - 7.2, label.upper())
        flags = "multiline" if multiline else ""
        self.f.textfield(
            name=self.name(key), tooltip=label, x=x + 1.5, y=top - h + 1.5, width=w - 3, height=h - 9.5,
            borderStyle="solid", borderWidth=0, borderColor=None, fillColor=None, textColor=INK,
            forceBorder=False, fontName="Helvetica", fontSize=0 if multiline else 9, fieldFlags=flags, value=value,
            annotationFlags="print",
        )

    def box(self, x, top, w, h, title=None):
        c = self.c
        c.setStrokeColor(LINE)
        c.setLineWidth(0.6)
        c.rect(x, top - h, w, h, stroke=1, fill=0)
        if title:
            c.setFillColor(FILL)
            c.rect(x, top - 12, w, 12, stroke=0, fill=1)
            c.setStrokeColor(LINE)
            c.line(x, top - 12, x + w, top - 12)
            c.setFillColor(NAVY)
            c.setFont("Helvetica-Bold", 6.8)
            c.drawString(x + 4, top - 8.6, title.upper())

    def check(self, x, y, label, key, size=8.5):
        c = self.c
        self.f.checkbox(
            name=self.name(key), tooltip=label, x=x, y=y, size=size, checked=False, buttonStyle="cross",
            borderWidth=0.7, borderColor=LINE, fillColor=WHITE, textColor=NAVY, forceBorder=True, annotationFlags="print",
        )
        c.setFillColor(INK)
        c.setFont("Helvetica", 7.6)
        c.drawString(x + size + 3, y + 1.6, label)

    # ----- bloques
    def header(self):
        c = self.c
        top = self.y
        c.setFillColor(CYAN)
        c.rect(M, top - 40, 4, 40, stroke=0, fill=1)
        c.setFillColor(NAVY)
        c.setFont("Helvetica-Bold", 25)
        c.drawString(M + 11, top - 26, TITLE)
        c.setFillColor(MUTED)
        c.setFont("Helvetica", 8.4)
        c.drawString(M + 11, top - 38, SUB)
        # tres campos de referencia a la derecha
        bw = 88
        x0 = M + CW - 3 * bw
        for i, (lab, key) in enumerate([("BOL #", "bol"), ("PRO #", "pro"), ("Date", "date")]):
            self.cell(x0 + i * bw, top - 2, bw, 38, lab, key)
        c.setStrokeColor(NAVY)
        c.setLineWidth(1.6)
        c.line(M, top - 46, M + CW, top - 46)
        self.y = top - 46 - GAP - 1

    def two_cols(self, left, right, rows):
        """Dos cajas con cabecera y `rows` filas de campos. left/right = (titulo, [fila,...]) con fila = [(label,key),...] (1 o 2 campos)."""
        top = self.y
        h = 12 + rows * ROW
        w = (CW - 8) / 2
        for ix, (title, fields) in enumerate((left, right)):
            x = M + ix * (w + 8)
            self.box(x, top, w, h, title)
            for r, row in enumerate(fields):
                ytop = top - 12 - r * ROW
                cw = w / len(row)
                for j, (lab, key) in enumerate(row):
                    self.cell(x + j * cw, ytop, cw, ROW, lab, key)
        self.y = top - h - GAP

    def charges(self):
        top = self.y
        w = (CW - 8) / 2
        h = 12 + 2 * ROW
        # izquierda: terminos de flete
        self.box(M, top, w, h, "Freight charges")
        self.check(M + 8, top - 12 - 14, "Prepaid", "prepaid")
        self.check(M + 68, top - 12 - 14, "Collect", "collect")
        self.check(M + 125, top - 12 - 14, "Third party", "third")
        self.cell(M, top - 12 - ROW, w, ROW, "Declared value ($), if any", "declared")
        # derecha: a quien se factura
        x = M + w + 8
        self.box(x, top, w, h, "Bill freight charges to (third party or broker)")
        self.cell(x, top - 12, w, ROW, "Company name", "billto")
        self.cell(x, top - 12 - ROW, w, ROW, "Address, phone and email", "billto_addr")
        self.y = top - h - GAP

    def freight(self):
        c = self.c
        top = self.y
        cols = [("HU qty", 38), ("HU type", 50), ("Pieces", 42), ("HM", 26), ("Description of articles and special marks", 230),
                ("Weight (lbs)", 62), ("NMFC #", 66), ("Class", 38)]
        rows = 6
        h = 12 + 20 + rows * ROW + ROW
        self.box(M, top, CW, h, "Freight description")
        # cabeceras de columna
        x = M
        yh = top - 12
        c.setFillColor(HexColor("#F6F9FB"))
        c.rect(M, yh - 20, CW, 20, stroke=0, fill=1)
        c.setStrokeColor(LINE)
        c.setLineWidth(0.6)
        c.line(M, yh - 20, M + CW, yh - 20)
        xs = []
        for lab, cw in cols:
            xs.append((x, cw))
            c.setFillColor(MUTED)
            c.setFont("Helvetica-Bold", 5.8)
            parts = lab.upper().split(" (") if "(" in lab else [lab.upper()]
            if lab == "Description of articles and special marks":
                c.drawString(x + 4, yh - 12, lab.upper())
            else:
                c.drawString(x + 4, yh - 9.5, parts[0])
                if len(parts) > 1:
                    c.setFont("Helvetica", 5.8)
                    c.drawString(x + 4, yh - 16.5, "(" + parts[1].lower())
            if x > M:
                c.line(x, yh, x, top - h)
            x += cw
        # filas
        for r in range(rows):
            ytop = yh - 20 - r * ROW
            c.setStrokeColor(LINE)
            c.line(M, ytop - ROW, M + CW, ytop - ROW)
            for (cx, cw), key in zip(xs, ["hu_qty", "hu_type", "pieces", None, "desc", "weight", "nmfc", "class"]):
                if key is None:       # HM: casilla
                    self.check(cx + (cw - 8.5) / 2, ytop - ROW + (ROW - 8.5) / 2, "", f"hm{r + 1}")
                    continue
                self.f.textfield(
                    name=self.name(f"{key}{r + 1}"), tooltip=f"{key} row {r + 1}", x=cx + 1.5, y=ytop - ROW + 1.5, width=cw - 3, height=ROW - 3,
                    borderWidth=0, borderColor=None, fillColor=None, textColor=INK, forceBorder=False, fontName="Helvetica", fontSize=9,
                    annotationFlags="print",
                )
        # totales
        ytop = yh - 20 - rows * ROW
        c.setFillColor(FILL)
        c.rect(M + 0.3, ytop - ROW, CW - 0.6, ROW - 0.3, stroke=0, fill=1)
        c.setFillColor(NAVY)
        c.setFont("Helvetica-Bold", 6.6)
        c.drawRightString(xs[4][0] + xs[4][1] - 6, ytop - 11.5, "TOTAL PIECES AND WEIGHT")
        for idx, key in ((2, "total_pieces"), (5, "total_weight")):
            cx, cw = xs[idx]
            self.f.textfield(
                name=self.name(key), tooltip=key.replace("_", " "), x=cx + 1.5, y=ytop - ROW + 1.5, width=cw - 3, height=ROW - 3, borderWidth=0,
                borderColor=None, fillColor=None, textColor=NAVY, forceBorder=False, fontName="Helvetica-Bold", fontSize=9, annotationFlags="print",
            )
        # lineas verticales del total
        c.setStrokeColor(LINE)
        for cx, cw in xs[1:]:
            c.line(cx, ytop, cx, ytop - ROW)
        self.y = top - h - GAP

    def instructions(self):
        top = self.y
        h = 12 + 3 * 15
        wl = 352
        wr = CW - wl - 8
        self.box(M, top, wl, h, "Special instructions")
        c = self.c
        c.setFillColor(MUTED)
        c.setFont("Helvetica", 5.8)
        c.drawString(M + 4, top - 18.5, "Appointment, temperature setpoint, hazmat details, lumper, accessorials")
        self.f.textfield(
            name=self.name("instructions"), tooltip="Special instructions", x=M + 1.5, y=top - h + 1.5, width=wl - 3, height=h - 22,
            borderWidth=0, borderColor=None, fillColor=None, textColor=INK, forceBorder=False, fontName="Helvetica", fontSize=9,
            fieldFlags="multiline", annotationFlags="print",
        )
        x = M + wl + 8
        self.box(x, top, wr, h, "Accessorials and flags")
        items = [("Liftgate", "liftgate"), ("Appointment", "appt"), ("Inside delivery", "inside"), ("Hazmat", "hazmat"), ("Lumper", "lumper"), ("Pallets exchanged", "pallets")]
        for i, (lab, key) in enumerate(items):
            col, row = i % 2, i // 2
            self.check(x + 8 + col * 88, top - 12 - 12 - row * 15, lab, key)
        self.y = top - h - GAP

    def times(self):
        top = self.y
        w = (CW - 8) / 2
        h = 12 + ROW
        for ix, (title, key) in enumerate((("At pickup", "pu"), ("At delivery", "dl"))):
            x = M + ix * (w + 8)
            self.box(x, top, w, h, title)
            cw = w / 3
            for j, lab in enumerate(("Date", "Time in", "Time out")):
                self.cell(x + j * cw, top - 12, cw, ROW, lab, f"{key}_{lab.lower().replace(' ', '_')}")
        self.y = top - h - GAP

    def statement(self):
        c = self.c
        from reportlab.lib.styles import ParagraphStyle
        from reportlab.platypus import Paragraph
        st = ParagraphStyle("s", fontName="Helvetica", fontSize=6.7, leading=8.2, textColor=MUTED)
        p = Paragraph(STATEMENT, st)
        pw, ph = p.wrap(CW, 40)
        p.drawOn(c, M, self.y - ph)
        self.y -= ph + GAP + 1

    def signatures(self):
        c = self.c
        top = self.y
        w = (CW - 16) / 3
        sig_h = 34
        h = 12 + sig_h + ROW + ROW
        titles = [("Shipper signature", "shipper"), ("Driver / carrier signature", "driver"), ("Receiver signature", "receiver")]
        for i, (title, key) in enumerate(titles):
            x = M + i * (w + 8)
            self.box(x, top, w, h, title)
            # linea de firma
            c.setStrokeColor(LINE)
            c.setLineWidth(0.6)
            c.setDash(1, 2)
            c.line(x + 8, top - 12 - sig_h + 8, x + w - 8, top - 12 - sig_h + 8)
            c.setDash()
            c.setFillColor(MUTED)
            c.setFont("Helvetica", 5.8)
            c.drawString(x + 8, top - 12 - sig_h + 1.5, "SIGN HERE")
            self.cell(x, top - 12 - sig_h, w, ROW, "Printed name", f"{key}_name")
            half = w / 2
            self.cell(x, top - 12 - sig_h - ROW, half, ROW, "Date", f"{key}_date")
            self.cell(x + half, top - 12 - sig_h - ROW, half, ROW, "Time", f"{key}_time")
        self.y = top - h - GAP

    def receiver_notes(self):
        top = self.y
        h = 12 + 2 * 11 + 6
        w1 = 130
        self.box(M, top, w1, h, "Delivery check")
        self.check(M + 8, top - 12 - 11, "Received in good order", "good_order")
        self.check(M + 8, top - 12 - 11 - 12, "Exceptions noted", "exceptions")
        x = M + w1 + 8
        w2 = CW - w1 - 8
        self.box(x, top, w2, h, "Receiver notes: shortage, overage, damage (OS&D) and pieces received")
        self.f.textfield(
            name=self.name("osd"), tooltip="Receiver notes", x=x + 1.5, y=top - h + 1.5, width=w2 - 3, height=h - 14, borderWidth=0, borderColor=None,
            fillColor=None, textColor=INK, forceBorder=False, fontName="Helvetica", fontSize=9, fieldFlags="multiline", annotationFlags="print",
        )
        self.y = top - h - GAP

    def footer(self):
        c = self.c
        c.setFillColor(MUTED)
        c.setFont("Helvetica", 6.2)
        c.drawCentredString(W / 2, M - 13, FOOT)
        c.setFillColor(CYAN)
        c.rect(M, M - 5, CW, 0.8, stroke=0, fill=1)


def build_pdf(path):
    f = Form(path)
    f.header()
    f.two_cols(
        ("Shipper (from)", [[("Company name", "ship_name")], [("Street address", "ship_addr")], [("City", "ship_city"), ("State", "ship_state"), ("ZIP", "ship_zip")], [("Contact and phone", "ship_contact")]]),
        ("Consignee (to)", [[("Company name", "cons_name")], [("Street address", "cons_addr")], [("City", "cons_city"), ("State", "cons_state"), ("ZIP", "cons_zip")], [("Contact and phone", "cons_contact")]]),
        4,
    )
    f.two_cols(
        ("Carrier", [[("Carrier name", "car_name")], [("MC #", "car_mc"), ("USDOT #", "car_dot")], [("Driver name", "car_driver"), ("Truck #", "car_truck")], [("Trailer #", "car_trailer"), ("Seal #", "car_seal")]]),
        ("Reference numbers", [[("PO / customer reference", "ref_po")], [("Load # / broker reference", "ref_load")], [("Pickup #", "ref_pu"), ("Delivery #", "ref_dl")], [("Pickup appointment", "ref_apt_pu"), ("Delivery appointment", "ref_apt_dl")]]),
        4,
    )
    f.charges()
    f.freight()
    f.instructions()
    f.times()
    f.statement()
    f.signatures()
    f.receiver_notes()
    f.footer()
    if f.y < M - 1:
        sys.exit(f"El contenido se sale de la página (y={f.y:.1f})")
    print(f"PDF: espacio sobrante {f.y - (M - 1):.1f} pt")
    f.c.showPage()
    f.c.save()
    fix_acroform(path)


def fix_acroform(path):
    """reportlab deja /DR sin las fuentes que usan los campos (/Helv, /ZaDb) y con /Font duplicado: Acrobat y otros lectores estrictos se quejan.
    Se reescribe el diccionario de recursos del formulario y se pide a los lectores que regeneren la apariencia al teclear."""
    from pypdf import PdfWriter
    from pypdf.generic import BooleanObject, DictionaryObject, NameObject

    w = PdfWriter(clone_from=path)
    af = w._root_object["/AcroForm"]
    fonts = DictionaryObject()
    for key, base, enc in (("/Helv", "/Helvetica", True), ("/HeBo", "/Helvetica-Bold", True), ("/ZaDb", "/ZapfDingbats", False)):
        d = DictionaryObject({NameObject("/Type"): NameObject("/Font"), NameObject("/Subtype"): NameObject("/Type1"), NameObject("/BaseFont"): NameObject(base)})
        if enc:
            d[NameObject("/Encoding")] = NameObject("/WinAnsiEncoding")
        fonts[NameObject(key)] = w._add_object(d)
    af[NameObject("/DR")] = DictionaryObject({NameObject("/Font"): fonts})
    af[NameObject("/NeedAppearances")] = BooleanObject(True)
    w.add_metadata({"/Title": "Bill of Lading template", "/Author": "NorthStar Freight Solutions LLC", "/Subject": "Free fillable bill of lading (straight BOL) template"})
    with open(path, "wb") as fh:
        w.write(fh)


# ---------------------------------------------------------------- DOCX
def build_docx(path):
    from docx import Document
    from docx.enum.table import WD_ROW_HEIGHT_RULE
    from docx.enum.text import WD_ALIGN_PARAGRAPH
    from docx.oxml import OxmlElement, parse_xml
    from docx.oxml.ns import qn
    from docx.shared import Inches, Pt, RGBColor

    doc = Document()
    sec = doc.sections[0]
    sec.page_width, sec.page_height = Inches(8.5), Inches(11)
    sec.left_margin = sec.right_margin = Inches(0.42)
    sec.top_margin, sec.bottom_margin = Inches(0.38), Inches(0.5)
    sec.footer_distance = Inches(0.25)
    st = doc.styles["Normal"]
    st.font.name = "Arial"
    st.element.rPr.rFonts.set(qn("w:eastAsia"), "Arial")
    st.font.size = Pt(9)
    st.paragraph_format.space_after = Pt(0)
    st.paragraph_format.space_before = Pt(0)
    st.paragraph_format.line_spacing = 1.0
    TW = 8.5 - 0.84                 # ancho útil en pulgadas
    EMU = 914400

    def rgb(h):
        return RGBColor.from_string(h.lstrip("#").upper())

    def tc_border(tc, color="9FB0C0", sz=4, none=False):
        tcPr = tc.get_or_add_tcPr()
        b = OxmlElement("w:tcBorders")
        for edge in ("top", "left", "bottom", "right"):
            e = OxmlElement(f"w:{edge}")
            e.set(qn("w:val"), "nil" if none else "single")
            if not none:
                e.set(qn("w:sz"), str(sz))
                e.set(qn("w:space"), "0")
                e.set(qn("w:color"), color)
            b.append(e)
        tcPr.append(b)

    def tc_shade(tc, fill):
        tcPr = tc.get_or_add_tcPr()
        s_ = OxmlElement("w:shd")
        s_.set(qn("w:val"), "clear")
        s_.set(qn("w:color"), "auto")
        s_.set(qn("w:fill"), fill)
        tcPr.append(s_)

    def tc_margins(tc, top=15, bottom=15, left=70, right=70):
        tcPr = tc.get_or_add_tcPr()
        m = OxmlElement("w:tcMar")
        for k, v in (("top", top), ("left", left), ("bottom", bottom), ("right", right)):
            e = OxmlElement(f"w:{k}")
            e.set(qn("w:w"), str(v))
            e.set(qn("w:type"), "dxa")
            m.append(e)
        tcPr.append(m)

    class Grid:
        """Tabla de una sola rejilla (sin tablas anidadas): cada fila es una lista de (span, kind, texto)."""

        def __init__(self, units, widths=None):
            self.units = units
            self.ws = widths or [TW / units] * units
            self.rows = []
            self.table = doc.add_table(rows=0, cols=units)
            self.table.autofit = False
            tblPr = self.table._tbl.tblPr
            lay = OxmlElement("w:tblLayout")
            lay.set(qn("w:type"), "fixed")
            tblPr.append(lay)
            for i, w in enumerate(self.ws):
                self.table.columns[i].width = int(w * EMU)

        def add(self, cells, height=None):
            row = self.table.add_row()
            if height:
                row.height = Inches(height)
                row.height_rule = WD_ROW_HEIGHT_RULE.AT_LEAST
            i = 0
            for span, kind, text in cells:
                c = row.cells[i]
                if span > 1:
                    c = c.merge(row.cells[i + span - 1])
                tc = c._tc
                tcPr = tc.get_or_add_tcPr()
                for old in tcPr.findall(qn("w:tcW")):
                    tcPr.remove(old)
                w = OxmlElement("w:tcW")
                w.set(qn("w:w"), str(int(sum(self.ws[i:i + span]) * 1440)))
                w.set(qn("w:type"), "dxa")
                tcPr.insert(0, w)
                self.fill(c, tc, kind, text)
                order = ["tcW", "gridSpan", "vMerge", "tcBorders", "shd", "noWrap", "tcMar", "textDirection", "tcFitText", "vAlign", "hideMark"]
                kids = sorted(list(tcPr), key=lambda e: order.index(e.tag.split("}")[1]) if e.tag.split("}")[1] in order else 99)
                for kid in list(tcPr):
                    tcPr.remove(kid)
                for kid in kids:
                    tcPr.append(kid)
                i += span

        def fill(self, c, tc, kind, text):
            if kind == "blank":
                tc_border(tc, none=True)
                return
            tc_border(tc)
            tc_margins(tc)
            p = c.paragraphs[0]
            if kind == "head":
                tc_shade(tc, "EAF0F5")
                r = p.add_run(text.upper())
                r.font.size = Pt(6.8)
                r.font.bold = True
                r.font.color.rgb = rgb("04132A")
            elif kind == "colhead":
                tc_shade(tc, "F6F9FB")
                r = p.add_run(text.upper())
                r.font.size = Pt(5.8)
                r.font.bold = True
                r.font.color.rgb = rgb("5B6B7B")
            elif kind == "field":
                r = p.add_run(text.upper())
                r.font.size = Pt(5.8)
                r.font.color.rgb = rgb("5B6B7B")
                q = c.add_paragraph()
                q.paragraph_format.space_before = Pt(2)
                q.add_run(" ").font.size = Pt(9)
            elif kind == "cell":
                p.add_run(" ")
            elif kind == "total":
                tc_shade(tc, "EAF0F5")
                p.add_run(" ")
            elif kind == "totallabel":
                tc_shade(tc, "EAF0F5")
                p.alignment = WD_ALIGN_PARAGRAPH.RIGHT
                r = p.add_run(text)
                r.font.size = Pt(6.6)
                r.font.bold = True
                r.font.color.rgb = rgb("04132A")
            elif kind == "hm":
                p.alignment = WD_ALIGN_PARAGRAPH.CENTER
                checkbox(p, "")
            elif kind == "checks":
                p.paragraph_format.space_before = Pt(3)
                for i, it in enumerate(text):
                    if i and i % text_per_line == 0:
                        p = c.add_paragraph()
                        p.paragraph_format.space_before = Pt(2)
                    checkbox(p, it)
            elif kind == "hint":
                r = p.add_run(text.upper())
                r.font.size = Pt(5.8)
                r.font.color.rgb = rgb("5B6B7B")
                c.add_paragraph().add_run(" ")
            elif kind == "sign":
                p.add_run(" ")
                q = c.add_paragraph()
                r = q.add_run("SIGN HERE")
                r.font.size = Pt(5.8)
                r.font.color.rgb = rgb("5B6B7B")

    text_per_line = 2

    def checkbox(paragraph, text, size=9):
        sdt = parse_xml(
            '<w:sdt xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" '
            'xmlns:w14="http://schemas.microsoft.com/office/word/2010/wordml"><w:sdtPr><w14:checkbox><w14:checked w14:val="0"/>'
            '<w14:checkedState w14:val="2612" w14:font="MS Gothic"/><w14:uncheckedState w14:val="2610" w14:font="MS Gothic"/></w14:checkbox></w:sdtPr>'
            '<w:sdtContent><w:r><w:rPr><w:rFonts w:ascii="MS Gothic" w:eastAsia="MS Gothic" w:hAnsi="MS Gothic" w:hint="eastAsia"/>'
            f'<w:sz w:val="{size * 2}"/></w:rPr><w:t>\u2610</w:t></w:r></w:sdtContent></w:sdt>'
        )
        paragraph._p.append(sdt)
        if text:
            r = paragraph.add_run(" " + text + "   ")
            r.font.size = Pt(7.8)

    def spacer(pt=4):
        p = doc.add_paragraph()
        p.paragraph_format.line_spacing = Pt(pt)
        p.add_run("").font.size = Pt(1)

    RH = 0.27

    # --- título + referencias
    g = Grid(12)
    g.add([(6, "blank", ""), (2, "field", "BOL #"), (2, "field", "PRO #"), (2, "field", "Date")], height=0.5)
    cell = g.table.rows[0].cells[0]
    p = cell.paragraphs[0]
    r = p.add_run("BILL OF LADING")
    r.font.size = Pt(25)
    r.font.bold = True
    r.font.color.rgb = rgb("04132A")
    q = cell.add_paragraph()
    r = q.add_run("Straight bill of lading, not negotiable")
    r.font.size = Pt(8.4)
    r.font.color.rgb = rgb("5B6B7B")
    pr = doc.add_paragraph()
    pPr = pr._p.get_or_add_pPr()
    bd = OxmlElement("w:pBdr")
    bt = OxmlElement("w:bottom")
    bt.set(qn("w:val"), "single")
    bt.set(qn("w:sz"), "16")
    bt.set(qn("w:space"), "1")
    bt.set(qn("w:color"), "04132A")
    bd.append(bt)
    pPr.append(bd)
    pr.paragraph_format.line_spacing = Pt(3)
    spacer(3)

    def pair(left, right, rows):
        g = Grid(12)
        g.add([(6, "head", left[0]), (6, "head", right[0])])
        for r in range(rows):
            cells = []
            for side in (left[1], right[1]):
                fields = side[r]
                span = 6 // len(fields)
                cells += [(span, "field", f) for f in fields]
            g.add(cells, height=RH)
        spacer(4)

    pair(
        ("Shipper (from)", [["Company name"], ["Street address"], ["City", "State", "ZIP"], ["Contact and phone"]]),
        ("Consignee (to)", [["Company name"], ["Street address"], ["City", "State", "ZIP"], ["Contact and phone"]]),
        4,
    )
    pair(
        ("Carrier", [["Carrier name"], ["MC #", "USDOT #"], ["Driver name", "Truck #"], ["Trailer #", "Seal #"]]),
        ("Reference numbers", [["PO / customer reference"], ["Load # / broker reference"], ["Pickup #", "Delivery #"], ["Pickup appointment", "Delivery appointment"]]),
        4,
    )

    # --- cargos
    g = Grid(12)
    g.add([(6, "head", "Freight charges"), (6, "head", "Bill freight charges to (third party or broker)")])
    text_per_line = 3
    g.add([(6, "checks", ["Prepaid", "Collect", "Third party"]), (6, "field", "Company name")], height=RH)
    g.add([(6, "field", "Declared value ($), if any"), (6, "field", "Address, phone and email")], height=RH)
    spacer(4)

    # --- tabla de carga
    cols = [("HU qty", 0.50), ("HU type", 0.68), ("Pieces", 0.58), ("HM", 0.36), ("Description of articles and special marks", 3.20), ("Weight (lbs)", 0.86), ("NMFC #", 0.92), ("Class", 0.56)]
    k = TW / sum(c for _, c in cols)
    g = Grid(len(cols), [c * k for _, c in cols])
    g.add([(len(cols), "head", "Freight description")])
    g.add([(1, "colhead", lab) for lab, _ in cols], height=0.22)
    for _ in range(6):
        g.add([(1, "cell", ""), (1, "cell", ""), (1, "cell", ""), (1, "hm", ""), (1, "cell", ""), (1, "cell", ""), (1, "cell", ""), (1, "cell", "")], height=0.26)
    g.add([(2, "total", ""), (1, "total", ""), (2, "totallabel", "TOTAL PIECES AND WEIGHT"), (1, "total", ""), (2, "total", "")], height=0.26)
    spacer(4)

    # --- instrucciones y accesorios
    g = Grid(12)
    g.add([(8, "head", "Special instructions"), (4, "head", "Accessorials and flags")])
    text_per_line = 2
    g.add([(8, "hint", "Appointment, temperature setpoint, hazmat details, lumper, accessorials"),
           (4, "checks", ["Liftgate", "Appointment", "Inside delivery", "Hazmat", "Lumper", "Pallets exchanged"])], height=0.58)
    spacer(4)

    # --- tiempos
    g = Grid(12)
    g.add([(6, "head", "At pickup"), (6, "head", "At delivery")])
    g.add([(2, "field", "Date"), (2, "field", "Time in"), (2, "field", "Time out"), (2, "field", "Date"), (2, "field", "Time in"), (2, "field", "Time out")], height=RH)
    spacer(3)

    p = doc.add_paragraph()
    r = p.add_run(STATEMENT)
    r.font.size = Pt(6.7)
    r.font.color.rgb = rgb("5B6B7B")
    spacer(4)

    # --- firmas
    g = Grid(12)
    g.add([(4, "head", "Shipper signature"), (4, "head", "Driver / carrier signature"), (4, "head", "Receiver signature")])
    g.add([(4, "sign", "")] * 3, height=0.5)
    g.add([(4, "field", "Printed name")] * 3, height=RH)
    g.add([(2, "field", "Date"), (2, "field", "Time")] * 3, height=RH)
    spacer(4)

    # --- notas del receptor
    g = Grid(12)
    g.add([(3, "head", "Delivery check"), (9, "head", "Receiver notes: shortage, overage, damage (OS&D) and pieces received")])
    text_per_line = 1
    g.add([(3, "checks", ["Received in good order", "Exceptions noted"]), (9, "cell", "")], height=0.44)

    # --- pie
    fp = sec.footer.paragraphs[0]
    fp.alignment = WD_ALIGN_PARAGRAPH.CENTER
    r = fp.add_run(FOOT)
    r.font.size = Pt(6.2)
    r.font.color.rgb = rgb("5B6B7B")

    core = doc.core_properties
    core.title = "Bill of Lading template"
    core.author = "NorthStar Freight Solutions LLC"
    core.subject = "Free bill of lading (straight BOL) template"
    core.comments = "General template, not legal advice."
    doc.save(path)


if __name__ == "__main__":
    os.makedirs(OUT, exist_ok=True)
    build_pdf(os.path.join(OUT, "bol-template.pdf"))
    build_docx(os.path.join(OUT, "bol-template.docx"))
    print("OK:", os.path.join(OUT, "bol-template.pdf"), os.path.join(OUT, "bol-template.docx"))

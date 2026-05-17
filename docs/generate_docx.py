"""Convert DOKUMENTASI_SISTEM.md to professional DOCX."""

import re
from docx import Document
from docx.shared import Pt, Inches, Cm, RGBColor
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.enum.table import WD_TABLE_ALIGNMENT
from docx.enum.style import WD_STYLE_TYPE
from docx.oxml.ns import qn
from docx.oxml import OxmlElement

doc = Document()

# ── Page Setup ──
for section in doc.sections:
    section.top_margin = Cm(2.5)
    section.bottom_margin = Cm(2.5)
    section.left_margin = Cm(2.5)
    section.right_margin = Cm(2.5)

# ── Style helpers ──
style = doc.styles['Normal']
font = style.font
font.name = 'Calibri'
font.size = Pt(11)
font.color.rgb = RGBColor(0x33, 0x33, 0x33)
style.paragraph_format.space_after = Pt(6)
style.paragraph_format.line_spacing = 1.15

for level, size, color in [
    ('Heading 1', 22, RGBColor(0x1A, 0x56, 0x3E)),
    ('Heading 2', 16, RGBColor(0x1A, 0x56, 0x3E)),
    ('Heading 3', 13, RGBColor(0x2D, 0x7D, 0x5E)),
]:
    s = doc.styles[level]
    s.font.size = Pt(size)
    s.font.color.rgb = color
    s.font.bold = True
    s.paragraph_format.space_before = Pt(18)
    s.paragraph_format.space_after = Pt(8)
    s.paragraph_format.keep_with_next = True


def set_cell_shading(cell, color):
    """Set cell background color."""
    shading = OxmlElement('w:shd')
    shading.set(qn('w:fill'), color)
    shading.set(qn('w:val'), 'clear')
    cell._tc.get_or_add_tcPr().append(shading)


def add_table(headers, rows, col_widths=None):
    """Add a styled table."""
    table = doc.add_table(rows=1 + len(rows), cols=len(headers))
    table.style = 'Table Grid'
    table.alignment = WD_TABLE_ALIGNMENT.CENTER

    # Header row
    for i, h in enumerate(headers):
        cell = table.rows[0].cells[i]
        cell.text = ''
        p = cell.paragraphs[0]
        run = p.add_run(h)
        run.bold = True
        run.font.size = Pt(10)
        run.font.color.rgb = RGBColor(0xFF, 0xFF, 0xFF)
        p.alignment = WD_ALIGN_PARAGRAPH.CENTER
        set_cell_shading(cell, '1A563E')

    # Data rows
    for ri, row in enumerate(rows):
        for ci, val in enumerate(row):
            cell = table.rows[ri + 1].cells[ci]
            cell.text = ''
            p = cell.paragraphs[0]
            run = p.add_run(str(val))
            run.font.size = Pt(10)
            if ri % 2 == 1:
                set_cell_shading(cell, 'E8F5E9')

    if col_widths:
        for i, w in enumerate(col_widths):
            for row in table.rows:
                row.cells[i].width = Inches(w)

    doc.add_paragraph()  # spacing
    return table


def add_code_block(text):
    """Add a formatted code block (grey back, monospace)."""
    lines = text.strip().split('\n')
    for line in lines:
        p = doc.add_paragraph()
        p.paragraph_format.space_before = Pt(0)
        p.paragraph_format.space_after = Pt(0)
        p.paragraph_format.left_indent = Cm(1)
        run = p.add_run(line)
        run.font.name = 'Consolas'
        run.font.size = Pt(9)
        run.font.color.rgb = RGBColor(0x1A, 0x1A, 0x2E)
        # Grey background via shading on the paragraph
        shading = OxmlElement('w:shd')
        shading.set(qn('w:fill'), 'F5F5F5')
        shading.set(qn('w:val'), 'clear')
        p._p.get_or_add_pPr().append(shading)


def add_note(text):
    """Add a callout note."""
    p = doc.add_paragraph()
    run = p.add_run(f'  {text}')
    run.font.size = Pt(10)
    run.font.italic = True
    run.font.color.rgb = RGBColor(0x55, 0x55, 0x55)
    p.paragraph_format.left_indent = Cm(0.5)
    shading = OxmlElement('w:shd')
    shading.set(qn('w:fill'), 'FFF8E1')
    shading.set(qn('w:val'), 'clear')
    p._p.get_or_add_pPr().append(shading)


def add_warning(text):
    """Add a warning callout."""
    p = doc.add_paragraph()
    run = p.add_run(f'  ⚠️  {text}')
    run.bold = True
    run.font.size = Pt(10)
    run.font.color.rgb = RGBColor(0xC6, 0x28, 0x28)
    p.paragraph_format.left_indent = Cm(0.5)
    shading = OxmlElement('w:shd')
    shading.set(qn('w:fill'), 'FFEBEE')
    shading.set(qn('w:val'), 'clear')
    p._p.get_or_add_pPr().append(shading)


# ── Parse and build ──
with open('C:\\laragon\\www\\tanahara\\docs\\DOKUMENTASI_SISTEM.md', 'r', encoding='utf-8') as f:
    md = f.read()

# Remove ToC section (between first --- and # 1.)
md = re.sub(r'^---\n\n# DAFTAR ISI\n.*?\n---\n\n', '', md, flags=re.DOTALL)

# Process line by line
lines = md.split('\n')
i = 0
in_code_block = False
code_buffer = []
in_table = False
table_buffer = []

while i < len(lines):
    line = lines[i]
    stripped = line.strip()

    # Code block toggle
    if stripped.startswith('```'):
        if in_code_block:
            add_code_block('\n'.join(code_buffer))
            code_buffer = []
            in_code_block = False
        else:
            in_code_block = True
        i += 1
        continue

    if in_code_block:
        code_buffer.append(line)
        i += 1
        continue

    # Skip pure separator lines (--- without section headers)
    if stripped == '---':
        i += 1
        continue

    # Headings
    if stripped.startswith('### '):
        p = doc.add_heading(stripped[4:], level=3)
    elif stripped.startswith('## '):
        p = doc.add_heading(stripped[3:], level=2)
    elif stripped.startswith('# '):
        p = doc.add_heading(stripped[2:], level=1)
    # Table
    elif '|' in stripped and line.startswith('|'):
        table_buffer.append(stripped)
        # Check if next line is also a table row or separator
        while i + 1 < len(lines):
            next_s = lines[i + 1].strip()
            if next_s.startswith('|'):
                table_buffer.append(next_s)
                i += 1
            else:
                break
        # Process table
        # Filter out separator row (|---|)
        data_rows = [r for r in table_buffer if not re.match(r'^\|[-:\s|]+\|$', r)]
        if data_rows:
            headers = [h.strip() for h in data_rows[0].strip('|').split('|')]
            rows = []
            for r in data_rows[1:]:
                cells = [c.strip() for c in r.strip('|').split('|')]
                rows.append(cells)
            add_table(headers, rows)
        table_buffer = []
    # Quote / note
    elif stripped.startswith('> **⚠️'):
        add_warning(stripped.lstrip('> '))
    elif stripped.startswith('> '):
        add_note(stripped.lstrip('> '))
    # Regular paragraph
    elif stripped:
        # Check if it's bold label line like **Aspek**: Detail
        if '**' in line:
            p = doc.add_paragraph()
            parts = re.split(r'(\*\*.*?\*\*)', line)
            for part in parts:
                if part.startswith('**') and part.endswith('**'):
                    run = p.add_run(part.strip('*'))
                    run.bold = True
                elif part.strip():
                    run = p.add_run(part)
        else:
            p = doc.add_paragraph(stripped)
    else:
        # Empty line
        pass

    i += 1


# ── Footer note ──
doc.add_paragraph()
p = doc.add_paragraph()
p.alignment = WD_ALIGN_PARAGRAPH.CENTER
run = p.add_run('— Dokumen ini digenerate otomatis dari DOKUMENTASI_SISTEM.md —')
run.font.size = Pt(9)
run.font.color.rgb = RGBColor(0x99, 0x99, 0x99)
run.font.italic = True

# ── Save ──
output_path = 'C:\\laragon\\www\\tanahara\\docs\\DOKUMENTASI_SISTEM.docx'
doc.save(output_path)
print(f'OK: {output_path}')

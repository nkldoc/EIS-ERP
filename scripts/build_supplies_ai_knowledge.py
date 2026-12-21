#!/usr/bin/env python3
"""Extract text and tables from the EIS-DOCS production user manual."""

import argparse
import zipfile
from pathlib import Path
from xml.etree import ElementTree


NAMESPACE = {"w": "http://schemas.openxmlformats.org/wordprocessingml/2006/main"}
WORD_NS = "{http://schemas.openxmlformats.org/wordprocessingml/2006/main}"
REPOSITORY_ROOT = Path(__file__).resolve().parents[1]
DEFAULT_OUTPUT = REPOSITORY_ROOT / "app" / "knowledge" / "supplies-production-user-manual.md"


def paragraph_text(paragraph: ElementTree.Element) -> str:
    parts = []
    for node in paragraph.iter():
        if node.tag == WORD_NS + "t":
            parts.append(node.text or "")
        elif node.tag == WORD_NS + "tab":
            parts.append("    ")
        elif node.tag in (WORD_NS + "br", WORD_NS + "cr"):
            parts.append("\n")
    return "".join(parts).strip()


def extract_manual(source: Path) -> str:
    with zipfile.ZipFile(source) as document:
        root = ElementTree.fromstring(document.read("word/document.xml"))
    body = root.find("w:body", NAMESPACE)
    if body is None:
        raise ValueError("The Word document has no document body")

    lines = ["# EIS-DOCS คู่มือผู้ใช้งาน Production", ""]
    for child in body:
        if child.tag == WORD_NS + "p":
            text = paragraph_text(child)
            if not text:
                continue
            style = child.find("w:pPr/w:pStyle", NAMESPACE)
            style_name = style.get(WORD_NS + "val", "") if style is not None else ""
            if style_name.lower().startswith("heading"):
                heading_level = style_name[len("heading") :].strip()
                level = int(heading_level) if heading_level.isdigit() else 2
                lines.extend(["#" * min(max(level + 1, 2), 4) + " " + text, ""])
            else:
                lines.extend([text, ""])
        elif child.tag == WORD_NS + "tbl":
            for row in child.findall("w:tr", NAMESPACE):
                cells = []
                for cell in row.findall("w:tc", NAMESPACE):
                    paragraphs = [
                        paragraph_text(paragraph)
                        for paragraph in cell.findall("w:p", NAMESPACE)
                    ]
                    cells.append(" ".join(part for part in paragraphs if part))
                if any(cells):
                    lines.append(" | ".join(cells))
            lines.append("")

    content = "\n".join(lines).strip() + "\n"
    if len(content) < 1000:
        raise ValueError("The extracted manual is unexpectedly short")
    return content


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("source", type=Path, help="Path to EIS-DOCS_Production_User_Manual_TH.docx")
    parser.add_argument("--output", type=Path, default=DEFAULT_OUTPUT)
    args = parser.parse_args()
    if not args.source.is_file():
        parser.error("The source document does not exist")
    content = extract_manual(args.source)
    args.output.parent.mkdir(parents=True, exist_ok=True)
    args.output.write_text(content, encoding="utf-8", newline="\n")
    print("Imported {} characters into {}".format(len(content), args.output))


if __name__ == "__main__":
    main()

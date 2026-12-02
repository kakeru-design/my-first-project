#!/usr/bin/env python3
"""docs/nenun/<年>/*.md(年間の運勢の原稿)から、uranai-tools が読む nenun-data.php を作る。

使い方: python3 scripts/build-nenun.py
原稿の形式(見出しの名前は固定):
  # タイトル / ## キーワード / ## 総合運 / ## 恋愛運 / ## 仕事運 / ## 金運
  / ## 運気が上がりやすい月(12星座のみ。「- 4月: 理由」の箇条書き)
  / ## ラッキーカラー / ## ラッキーアイテム / ## 2027年を過ごすヒント(「◯年を過ごすヒント」)
"""
import importlib.util
import json
import pathlib
import re
import sys

ROOT = pathlib.Path(__file__).resolve().parent.parent
spec = importlib.util.spec_from_file_location("legal", ROOT / "scripts/build-legal-wxr.py")
legal = importlib.util.module_from_spec(spec)
spec.loader.exec_module(legal)

KEYS = ["aries", "taurus", "gemini", "cancer", "leo", "virgo", "libra", "scorpio", "sagittarius", "capricorn",
        "aquarius", "pisces", "ippaku", "jikoku", "sanpeki", "shiroku", "goou", "roppaku", "shichiseki", "happaku", "kyushi"]
SECTIONS = {"キーワード": "keyword", "総合運": "overall", "恋愛運": "love", "仕事運": "work", "金運": "money",
            "運気が上がりやすい月": "months", "ラッキーカラー": "color", "ラッキーアイテム": "item"}


def php_str(s):
    """PHPの単一引用符の文字列リテラル"""
    return "'" + s.replace("\\", "\\\\").replace("'", "\\'") + "'"


def parse(md):
    title = re.search(r"^#\s+(.+)$", md, re.M).group(1).strip()
    parts = re.split(r"^##\s+(.+)$", md, flags=re.M)
    out = {"title": title}
    for name, body in zip(parts[1::2], parts[2::2]):
        name, body = name.strip(), body.strip()
        key = SECTIONS.get(name) or ("hint" if name.endswith("を過ごすヒント") else None)
        if not key:
            print(f"  ! 知らない見出し: {name}", file=sys.stderr)
            continue
        if key == "months":
            out[key] = []
            for line in body.splitlines():
                m = re.match(r"^\s*[-*]\s*(\d{1,2})月\s*[::]\s*(.+)$", line)
                if m:
                    out[key].append([int(m.group(1)), m.group(2).strip()])
        elif key in ("keyword", "color", "item"):
            lines = [re.sub(r"^\s*[-*]\s*", "", l).strip() for l in body.splitlines() if l.strip()]
            out[key] = "・".join(lines)
        else:
            out[key] = legal.md_to_html(body)
    return out


def main():
    data = {}
    for ydir in sorted((ROOT / "docs/nenun").glob("[0-9][0-9][0-9][0-9]")):
        year = int(ydir.name)
        for path in sorted(ydir.glob("*.md")):
            if path.stem not in KEYS:
                print(f"  ! 対象外のファイル: {path.name}", file=sys.stderr)
                continue
            d = parse(path.read_text())
            missing = [k for k in ("keyword", "overall", "love", "work", "money", "hint") if k not in d]
            if missing:
                sys.exit(f"{path}: 見出しが足りません {missing}")
            data.setdefault(year, {})[path.stem] = d
        print(f"  {year}: {len(data.get(year, {}))}ページ")
    dest = ROOT / "sites/uranai/plugins/uranai-tools/nenun-data.php"
    dest.write_text("<?php\n// scripts/build-nenun.py が docs/nenun/ から自動生成。直接編集しない。\ndefined( 'ABSPATH' ) || exit;\nreturn json_decode( " + php_str(json.dumps(data, ensure_ascii=False)) + ", true );\n")
    print(f"-> {dest.relative_to(ROOT)}")


if __name__ == "__main__":
    main()

#!/usr/bin/env python3
"""docs/actress/{女優ID}.md(女優の紹介文の原稿)から、fanza-connector が読む actress-data.php を作る。

使い方: python3 scripts/build-actress-intros.py
原稿の形式: # 名前 / ## 紹介(段落) / ## こんな人におすすめ(箇条書き)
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


def php_str(s):
    return "'" + s.replace("\\", "\\\\").replace("'", "\\'") + "'"


def main():
    data = {}
    for path in sorted((ROOT / "docs/actress").glob("*.md")):
        if not path.stem.isdigit():
            print(f"  ! ファイル名は女優IDの数字にしてください: {path.name}", file=sys.stderr)
            continue
        md = path.read_text()
        name = re.search(r"^#\s+(.+)$", md, re.M).group(1).strip()
        parts = dict((k.strip(), v.strip()) for k, v in zip(*[iter(re.split(r"^##\s+(.+)$", md, flags=re.M)[1:])] * 2))
        if "紹介" not in parts:
            sys.exit(f"{path}: 「## 紹介」がありません")
        rec = [re.sub(r"^\s*[-*]\s*", "", l).strip() for l in parts.get("こんな人におすすめ", "").splitlines() if l.strip()]
        data[path.stem] = {"name": name, "intro": legal.md_to_html(parts["紹介"]), "recommend": rec}
    dest = ROOT / "sites/adult/plugins/fanza-connector/actress-data.php"
    dest.write_text("<?php\n// scripts/build-actress-intros.py が docs/actress/ から自動生成。直接編集しない。\ndefined( 'ABSPATH' ) || exit;\nreturn json_decode( " + php_str(json.dumps(data, ensure_ascii=False)) + ", true );\n")
    print(f"  {len(data)}人 -> {dest.relative_to(ROOT)}")


if __name__ == "__main__":
    main()

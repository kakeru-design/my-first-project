#!/usr/bin/env python3
"""ピック占いの原稿(docs/sns/pick/*.md)を uranai-tools/pick-data.php に変換する。

形式:
  # テーマ: ...
  ## 1 月
  ### タイトル: ...
  本文
  - 開運アクション: ...
  - ラッキーカラー: ...
使い方: python3 scripts/build-pick.py [原稿のフォルダ]
"""
import json
import pathlib
import re
import sys

ROOT = pathlib.Path(__file__).resolve().parent.parent
SRC = pathlib.Path(sys.argv[1]) if len(sys.argv) > 1 else ROOT / "docs/sns/pick"
OUT = ROOT / "sites/uranai/plugins/uranai-tools/pick-data.php"


def parse(path):
    text = path.read_text(encoding="utf-8")
    m = re.search(r"^#\s*テーマ[:：]\s*(.+)$", text, re.M)
    if not m:
        raise ValueError(f"{path.name}: テーマがありません")
    cards = []
    for block in re.split(r"^##\s+", text, flags=re.M)[1:]:
        head, _, body = block.partition("\n")
        hm = re.match(r"([123])\s*(\S)", head.strip())
        if not hm:
            raise ValueError(f"{path.name}: カードの見出し「{head}」の形が違います")
        title = re.search(r"^###\s*タイトル[:：]\s*(.+)$", body, re.M)
        action = re.search(r"^-\s*開運アクション[:：]\s*(.+)$", body, re.M)
        color = re.search(r"^-\s*ラッキーカラー[:：]\s*(.+)$", body, re.M)
        lines = [l.strip() for l in body.splitlines() if l.strip() and not l.lstrip().startswith(("#", "-"))]
        if not (title and action and color and lines):
            raise ValueError(f"{path.name}: カード{hm.group(1)}に足りない項目があります")
        cards.append({"kanji": hm.group(2), "title": title.group(1).strip(), "body": "".join(lines),
                      "action": action.group(1).strip(), "color": color.group(1).strip()})
    if len(cards) != 3:
        raise ValueError(f"{path.name}: カードが3枚ではありません({len(cards)}枚)")
    return {"theme": m.group(1).strip(), "cards": cards}


def php(v):
    if isinstance(v, dict):
        return "array(" + ", ".join(f"{php(k)} => {php(x)}" for k, x in v.items()) + ")"
    if isinstance(v, list):
        return "array(" + ", ".join(php(x) for x in v) + ")"
    return "'" + str(v).replace("\\", "\\\\").replace("'", "\\'") + "'"


def main():
    sets = [parse(p) for p in sorted(SRC.glob("*.md"))]
    OUT.write_text("<?php\n// scripts/build-pick.py で docs/sns/pick/*.md から作成。直接編集しない。\ndefined( 'ABSPATH' ) || exit;\nreturn array(\n"
                   + "".join(f"\t{php(s)},\n" for s in sets) + ");\n", encoding="utf-8")
    print(f"{OUT.relative_to(ROOT)}: {len(sets)}回分")


if __name__ == "__main__":
    main()

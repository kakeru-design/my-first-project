#!/usr/bin/env python3
"""docs/kyotei/venues/{場コード}.md(レース場の紹介文)から、kyotei-tools が読む venue-data.php を作る。
原稿の形式: # ボートレース◯◯ / ## 特徴(段落) / ## 予想のポイント(箇条書き)
使い方: python3 scripts/build-kyotei-venues.py
"""
import importlib.util
import json
import pathlib
import re

ROOT = pathlib.Path(__file__).resolve().parent.parent
spec = importlib.util.spec_from_file_location("legal", ROOT / "scripts/build-legal-wxr.py")
legal = importlib.util.module_from_spec(spec)
spec.loader.exec_module(legal)

data = {}
for path in sorted((ROOT / "docs/kyotei/venues").glob("[0-9][0-9].md")):
    parts = re.split(r"^##\s+(.+)$", path.read_text(), flags=re.M)
    sec = {k.strip(): v.strip() for k, v in zip(parts[1::2], parts[2::2])}
    points = [re.sub(r"^\s*[-*]\s*", "", l).strip() for l in sec.get("予想のポイント", "").splitlines() if l.strip()]
    data[path.stem] = {"feature": legal.md_to_html(sec.get("特徴", "")), "points": points}
s = json.dumps(data, ensure_ascii=False)
dest = ROOT / "sites/kyotei/plugins/kyotei-tools/venue-data.php"
dest.write_text("<?php\n// scripts/build-kyotei-venues.py が docs/kyotei/venues/ から自動生成。直接編集しない。\ndefined( 'ABSPATH' ) || exit;\nreturn json_decode( '" + s.replace("\\", "\\\\").replace("'", "\\'") + "', true );\n")
print(f"  {len(data)}場 -> {dest.relative_to(ROOT)}")

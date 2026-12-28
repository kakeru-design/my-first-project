# 競艇解析: 予想モデルの作り直し(model2.php の重み)

1. 公式の番組表(bYYMMDD.lzh)と競走成績(kYYMMDD.lzh)を1つのフォルダに集める
   (https://www1.mbrace.or.jp/od2/B/YYYYMM/ と /K/YYYYMM/)。
2. `php dump.php <LZHのフォルダ> races.jsonl` … 1レース1行に変換(選手の過去成績はその日より前だけ)。
3. `python3 fit.py 20261201` … 指定した日より前で学習し、それ以降で今のモデルと比べる(対数損失・◎の1着率・3連単の的中/回収)。
4. `python3 final.py > weights.json` … 全期間で学習した重み。`includes/model2.php` の `kt_model2_weights()` に写す。

材料の定義は fit.py の `feats()` と model2.php の `kt_m2_feats()` で同じにすること(変えたら両方)。

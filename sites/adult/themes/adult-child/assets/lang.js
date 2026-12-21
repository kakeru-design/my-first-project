/**
 * 言語の切り替え(ファンズピック)
 *
 * サイトの画面の言葉(メニュー・ボタン・見出し・年齢確認など)だけを、ブラウザの中で置き換える。
 * 作品名・女優名・ジャンル名は日本語のまま(FANZAの表記に合わせるため)。
 * URLは変えない(検索エンジンには日本語のページだけを見せる)。選んだ言語はこのブラウザに保存する。
 */
(function () {
	'use strict';

	var LANGS = [
		['ja', '日本語'],
		['en', 'English'],
		['zh-CN', '简体中文'],
		['zh-TW', '繁體中文'],
		['ko', '한국어']
	];
	var KEY = 'fz_lang';

	/* 1行 = [日本語, English, 简体中文, 繁體中文, 한국어] */
	var ROWS = [
		// ヘッダー・共通
		['検索', 'Search', '搜索', '搜尋', '검색'],
		['絞り込み検索', 'Filter search', '筛选搜索', '篩選搜尋', '상세 검색'],
		['今日の値下げ', "Today's price drops", '今日降价', '今日降價', '오늘의 가격 인하'],
		['アダルトグッズ', 'Adult goods', '成人用品', '成人用品', '성인 용품'],
		['今日の同人ガチャ', "Today's Doujin gacha", '今日同人扭蛋', '今日同人扭蛋', '오늘의 동인 가챠'],
		['同人ガチャ', 'Doujin gacha', '同人扭蛋', '同人扭蛋', '동인 가챠'],
		['押すたびに同人の作品が入れ替わります。迷ったときの運だめしに', 'Each spin shows different doujin titles. Try your luck when you can\'t decide', '每次点击都会换一批同人作品，犹豫时试试手气', '每次點擊都會換一批同人作品，猶豫時試試手氣', '누를 때마다 동인 작품이 바뀝니다. 고민될 때 운을 시험해 보세요'],
		['今日の漫画ガチャ', "Today's Manga gacha", '今日漫画扭蛋', '今日漫畫扭蛋', '오늘의 만화 가챠'],
		['漫画ガチャ', 'Manga gacha', '漫画扭蛋', '漫畫扭蛋', '만화 가챠'],
		['押すたびに漫画の作品が入れ替わります。迷ったときの運だめしに', 'Each spin shows different manga titles. Try your luck when you can\'t decide', '每次点击都会换一批漫画作品，犹豫时试试手气', '每次點擊都會換一批漫畫作品，猶豫時試試手氣', '누를 때마다 만화 작품이 바뀝니다. 고민될 때 운을 시험해 보세요'],
		['今日のゲームガチャ', "Today's Game gacha", '今日游戏扭蛋', '今日遊戲扭蛋', '오늘의 게임 가챠'],
		['ゲームガチャ', 'Game gacha', '游戏扭蛋', '遊戲扭蛋', '게임 가챠'],
		['押すたびにゲームの作品が入れ替わります。迷ったときの運だめしに', 'Each spin shows different game titles. Try your luck when you can\'t decide', '每次点击都会换一批游戏作品，犹豫时试试手气', '每次點擊都會換一批遊戲作品，猶豫時試試手氣', '누를 때마다 게임 작품이 바뀝니다. 고민될 때 운을 시험해 보세요'],
		['アダルトグッズの人気ランキング・新作', 'Adult goods: rankings and new arrivals', '成人用品人气排行与新品', '成人用品人氣排行與新品', '성인 용품 인기 랭킹·신상품'],
		['FANZA通販のグッズ', 'Goods from FANZA Shop', 'FANZA通贩商品', 'FANZA通販商品', 'FANZA 통판 상품'],
		['人気ランキング', 'Popular ranking', '人气排行', '人氣排行', '인기 랭킹'],
		['新着グッズ', 'New goods', '新品', '新品', '신상품'],
		['評価が高いグッズ', 'Top-rated goods', '好评商品', '好評商品', '평가가 높은 상품'],
		['評価が高い', 'Top-rated', '好评', '好評', '높은 평가'],
		['いま売れている順', 'Best-selling now', '当前热销', '目前熱銷', '지금 잘 팔리는 순'],
		['最近発売されたグッズ', 'Recently released goods', '最近上市的商品', '最近上市的商品', '최근 발매된 상품'],
		['レビューの評価が高い順', 'Highest review scores', '按评价从高到低', '依評價由高到低', '리뷰 평가가 높은 순'],
		['♡ お気に入り', '♡ Favorites', '♡ 收藏', '♡ 收藏', '♡ 즐겨찾기'],
		['動画', 'Videos', '视频', '影片', '동영상'],
		['同人', 'Doujin', '同人', '同人', '동인'],
		['漫画', 'Manga', '漫画', '漫畫', '만화'],
		['ゲーム', 'Games', '游戏', '遊戲', '게임'],
		['ホーム', 'Home', '首页', '首頁', '홈'],
		['品番・女優名・キーワードで探す', 'Search by product code, actress or keyword', '按番号、女优名或关键词搜索', '依番號、女優名或關鍵字搜尋', '품번·배우 이름·키워드로 검색'],
		['同人を作品名・サークル・キーワードで探す', 'Search doujin by title, circle or keyword', '按作品名、社团或关键词搜索同人', '依作品名、社團或關鍵字搜尋同人', '작품명·서클·키워드로 동인 검색'],
		['漫画を作品名・作者・キーワードで探す', 'Search manga by title, author or keyword', '按作品名、作者或关键词搜索漫画', '依作品名、作者或關鍵字搜尋漫畫', '작품명·작가·키워드로 만화 검색'],
		['ゲームを作品名・ブランド・キーワードで探す', 'Search games by title, brand or keyword', '按作品名、品牌或关键词搜索游戏', '依作品名、品牌或關鍵字搜尋遊戲', '작품명·브랜드·키워드로 게임 검색'],
		['FANZAで見る', 'View on FANZA', '在FANZA查看', '在FANZA查看', 'FANZA에서 보기'],
		['FANZA通販で見る', 'View on FANZA Shop', '在FANZA商城查看', '在FANZA商城查看', 'FANZA 쇼핑에서 보기'],
		['▶ サンプル動画', '▶ Sample video', '▶ 试看视频', '▶ 試看影片', '▶ 샘플 영상'],
		['▶ サンプル動画を再生', '▶ Play sample video', '▶ 播放试看视频', '▶ 播放試看影片', '▶ 샘플 영상 재생'],
		['お気に入りに追加', 'Add to favorites', '加入收藏', '加入收藏', '즐겨찾기에 추가'],
		['もっと見る ›', 'See more ›', '查看更多 ›', '查看更多 ›', '더 보기 ›'],
		['出演作品をもっと見る', 'More titles with her', '查看更多出演作品', '查看更多出演作品', '출연작 더 보기'],
		['おすすめ作品', 'Recommended', '推荐作品', '推薦作品', '추천 작품'],
		['いま人気の出演作', 'Popular now', '当前热门出演作', '目前熱門出演作', '지금 인기 출연작'],
		['もう一回引く', 'Draw again', '再抽一次', '再抽一次', '한 번 더 뽑기'],
		['ガチャを回す', 'Spin the gacha', '转动扭蛋', '轉動扭蛋', '가챠 돌리기'],
		['10連ガチャ', '10x gacha', '10连扭蛋', '10連扭蛋', '10연 가챠'],
		['当たり以上1枚確定', '1 Win or better guaranteed', '保底1张中奖以上', '保底1張中獎以上', '당첨 이상 1장 확정'],
		['10連 大当たり!', '10x JACKPOT!', '10连 大奖!', '10連 大獎!', '10연 대박!'],
		['10連 当たり!', '10x WIN!', '10连 中奖!', '10連 中獎!', '10연 당첨!'],
		['10連 ふつう', '10x Normal', '10连 普通', '10連 普通', '10연 보통'],
		['図鑑', 'Collection', '图鉴', '圖鑑', '도감'],
		['📖 図鑑', '📖 Collection', '📖 图鉴', '📖 圖鑑', '📖 도감'],
		['作品', 'Titles', '作品', '作品', '작품'],
		['女優', 'Actresses', '女优', '女優', '배우'],
		['全部', 'All', '全部', '全部', '전체'],
		['図鑑を消す', 'Clear collection', '清空图鉴', '清空圖鑑', '도감 지우기'],
		['まだありません。ガチャを回すと、ここに集まります。', 'Nothing yet. Spin the gacha to collect.', '暂无内容。转动扭蛋即可收集。', '目前沒有內容。轉動扭蛋即可收集。', '아직 없습니다. 가챠를 돌리면 여기에 모입니다.'],
		['図鑑はこのブラウザにだけ保存されます。レア度は引いたときの価格で、いちばん良かったものを残しています。', 'Your collection is saved only in this browser. Rarity is based on the price when pulled; the best one is kept.', '图鉴仅保存在此浏览器中。稀有度按抽到时的价格计算,保留最好的一次。', '圖鑑僅儲存在此瀏覽器中。稀有度依抽到時的價格計算,保留最好的一次。', '도감은 이 브라우저에만 저장됩니다. 레어도는 뽑았을 때의 가격 기준이며 가장 좋았던 것을 남깁니다.'],
		['1枚あたりの確率です。今日の価格の記録から計算しています(毎朝変わります)。10連ガチャで当たり以上が1枚も出なかったときは、1枚を当たり以上の作品に入れ替えます。', 'Chance per card, calculated from today’s price records (changes every morning). In a 10x pull with no Win or better, one card is swapped for a Win-or-better title.', '每张卡的概率,根据今日的价格记录计算(每天早上更新)。10连扭蛋若没有中奖以上,会将1张换成中奖以上的作品。', '每張卡的機率,依今日的價格紀錄計算(每天早上更新)。10連扭蛋若沒有中獎以上,會將1張換成中獎以上的作品。', '카드 1장당 확률입니다. 오늘의 가격 기록으로 계산합니다 (매일 아침 바뀜). 10연 가챠에서 당첨 이상이 없으면 1장을 당첨 이상 작품으로 바꿉니다.'],
		['大当たり!', 'JACKPOT!', '大奖!', '大獎!', '대박!'],
		['当たり!', 'WIN!', '中奖!', '中獎!', '당첨!'],
		['ふつう', 'Normal', '普通', '普通', '보통'],
		['大当たり', 'Jackpot', '大奖', '大獎', '대박'],
		['当たり', 'Win', '中奖', '中獎', '당첨'],
		['タップでスキップ', 'Tap to skip', '点击跳过', '點擊跳過', '탭하여 건너뛰기'],
		['𝕏 結果をシェア', '𝕏 Share result', '𝕏 分享结果', '𝕏 分享結果', '𝕏 결과 공유'],
		['排出率', 'Drop rates', '出货率', '出貨率', '배출 확률'],
		['1枚あたりの確率です。今日の価格の記録から計算しています(毎朝変わります)。', 'Chance per card, calculated from today’s price records (changes every morning).', '每张卡的概率,根据今日的价格记录计算(每天早上更新)。', '每張卡的機率,依今日的價格紀錄計算(每天早上更新)。', '카드 1장당 확률입니다. 오늘의 가격 기록으로 계산합니다 (매일 아침 바뀜).'],
		['※作品ガチャの「大当たり」は定価から50%以上安い作品、「当たり」は20%以上安い作品です(毎朝記録した価格)。女優ガチャの「大当たり」はベスト5の女優です。', '*Title gacha: "Jackpot" = 50%+ off list price, "Win" = 20%+ off (prices recorded every morning). Actress gacha: "Jackpot" = one of our top 5.', '※作品扭蛋的「大奖」是比定价便宜50%以上的作品,「中奖」是便宜20%以上的作品(每天早上记录的价格)。女优扭蛋的「大奖」是前五名女优。', '※作品扭蛋的「大獎」是比定價便宜50%以上的作品,「中獎」是便宜20%以上的作品(每天早上記錄的價格)。女優扭蛋的「大獎」是前五名女優。', '※작품 가챠의 "대박"은 정가보다 50% 이상 싼 작품, "당첨"은 20% 이상 싼 작품입니다 (매일 아침 기록한 가격). 배우 가챠의 "대박"은 베스트 5 배우입니다.'],
		['ベスト5が出た!', 'Top 5 pulled!', '抽到前五!', '抽到前五!', '베스트 5 등장!'],
		['履歴を消す', 'Clear history', '清除记录', '清除紀錄', '기록 삭제'],
		['この条件で探す', 'Search with these filters', '按此条件搜索', '依此條件搜尋', '이 조건으로 검색'],
		['人気作品の上位100本のうち、', 'Of the top 100 popular titles, ', '在热门作品前100部中,出演了', '在熱門作品前100部中,演出了', '인기 작품 상위 100편 중 '],
		['に出演しています。', ' feature her.', '。', '。', '에 출연했습니다.'],
		['まだありません。', 'Nothing here yet.', '暂无内容。', '目前沒有內容。', '아직 없습니다.'],
		// 年齢確認
		['年齢確認', 'Age verification', '年龄确认', '年齡確認', '연령 확인'],
		['このサイトには成人向けの内容が含まれます。', 'This site contains adult content.', '本网站含有成人内容。', '本網站含有成人內容。', '이 사이트에는 성인 콘텐츠가 포함되어 있습니다.'],
		['18歳未満の方はご利用いただけません。', 'You must be 18 or older to enter.', '未满18岁者禁止浏览。', '未滿18歲者禁止瀏覽。', '18세 미만은 이용할 수 없습니다.'],
		['18歳以上です(入場する)', 'I am 18 or older (Enter)', '我已满18岁(进入)', '我已滿18歲(進入)', '18세 이상입니다 (입장)'],
		['18歳未満です(退出する)', 'I am under 18 (Leave)', '我未满18岁(离开)', '我未滿18歲(離開)', '18세 미만입니다 (나가기)'],
		['当サイトは18歳未満の方の閲覧を固く禁止しています。', 'Viewing by anyone under 18 is strictly prohibited.', '本站严禁未满18岁者浏览。', '本站嚴禁未滿18歲者瀏覽。', '18세 미만의 열람을 엄격히 금지합니다.'],
		// トップの見出し
		['個人的イチオシ女優', 'Our top picks: actresses', '站长力荐女优', '站長力薦女優', '추천 배우'],
		['ファンズピックが推す、不動のベスト5', 'Our all-time top 5', 'FanzPick 力推的不动前五', 'FanzPick 力推的不動前五', '팬즈픽이 추천하는 베스트 5'],
		['今週の注目女優', "This week's featured actresses", '本周关注女优', '本週關注女優', '이번 주 주목 배우'],
		['人気作品に多く出演している女優(毎週月曜更新)', 'Actresses in many popular titles (updated every Monday)', '热门作品中出演较多的女优(每周一更新)', '熱門作品中出演較多的女優(每週一更新)', '인기 작품에 많이 출연한 배우 (매주 월요일 갱신)'],
		['もうすぐセール終了', 'Sales ending soon', '即将结束的特卖', '即將結束的特賣', '곧 끝나는 세일'],
		['終わる前にチェック', 'Check before they end', '趁结束前看看', '趁結束前看看', '끝나기 전에 확인하세요'],
		['人気の作品', 'Popular titles', '热门作品', '熱門作品', '인기 작품'],
		['いま売れている作品', 'Best sellers right now', '当前畅销作品', '目前暢銷作品', '지금 잘 팔리는 작품'],
		['同人の人気作品', 'Popular doujin', '热门同人', '熱門同人', '인기 동인'],
		['漫画の人気作品', 'Popular manga', '热门漫画', '熱門漫畫', '인기 만화'],
		['ゲームの人気作品', 'Popular games', '热门游戏', '熱門遊戲', '인기 게임'],
		['いま売れている順', 'By current sales', '按当前销量', '依目前銷量', '판매순'],
		['今日のガチャ', "Today's gacha", '今日扭蛋', '今日扭蛋', '오늘의 가챠'],
		['押すたびに作品と女優が入れ替わります。迷ったときの運だめしに', 'Each tap shows new titles and actresses. Try your luck when you can’t decide.', '每次点击都会换一批作品和女优。拿不定主意时试试手气', '每次點擊都會換一批作品和女優。拿不定主意時試試手氣', '누를 때마다 작품과 배우가 바뀝니다. 고민될 때 운을 시험해 보세요'],
		['作品ガチャ', 'Title gacha', '作品扭蛋', '作品扭蛋', '작품 가챠'],
		['女優ガチャ', 'Actress gacha', '女优扭蛋', '女優扭蛋', '배우 가챠'],
		['新着作品', 'New releases', '新作', '新作', '신작'],
		['最近配信された作品', 'Recently released', '最近上架的作品', '最近上架的作品', '최근 배포된 작품'],
		['人気のアダルトグッズ', 'Popular adult goods', '热门成人用品', '熱門成人用品', '인기 성인 용품'],
		['FANZA通販で売れているグッズ', 'Best sellers on FANZA Shop', 'FANZA商城的畅销商品', 'FANZA商城的暢銷商品', 'FANZA 쇼핑 인기 상품'],
		['女優から探す', 'Browse by actress', '按女优查找', '依女優查找', '배우로 찾기'],
		['人気作品に出ている女優', 'Actresses in popular titles', '出演热门作品的女优', '出演熱門作品的女優', '인기 작품 출연 배우'],
		['ジャンルから探す', 'Browse by genre', '按类型查找', '依類型查找', '장르로 찾기'],
		['いま人気のジャンル', 'Popular genres', '当前热门类型', '目前熱門類型', '지금 인기 장르'],
		['新着記事', 'Latest articles', '最新文章', '最新文章', '최신 글'],
		// 値下げ・セール
		['前日より値下げされた作品', 'Cheaper than yesterday', '比前一天降价的作品', '比前一天降價的作品', '어제보다 가격이 내려간 작품'],
		['値下げ率の高い順', 'By biggest drop', '按降价幅度', '依降價幅度', '인하율 높은 순'],
		['いまセール中の作品', 'On sale now', '正在特卖的作品', '正在特賣的作品', '지금 세일 중인 작품'],
		['いまセール中', 'On sale now', '正在特卖', '正在特賣', '지금 세일 중'],
		['定価からの割引率が高い順', 'By discount from list price', '按折扣率从高到低', '依折扣率由高到低', '정가 대비 할인율 높은 순'],
		['割引率の高い順', 'Biggest discount', '折扣率从高到低', '折扣率由高到低', '할인율 높은 순'],
		['FANZAの売れている順', 'FANZA best sellers', 'FANZA销量排序', 'FANZA銷量排序', 'FANZA 판매순'],
		['新着の作品', 'New releases', '新作', '新作', '신작'],
		['最近配信された順', 'Newest first', '按上架时间', '依上架時間', '최신순'],
		['同人を探す', 'Browse doujin', '查找同人', '查找同人', '동인 찾기'],
		['人気のサークル', 'Popular circles', '热门社团', '熱門社團', '인기 서클'],
		// 絞り込み検索
		['作品を絞り込んで探す', 'Filter search', '筛选作品', '篩選作品', '작품 상세 검색'],
		['キーワード', 'Keyword', '关键词', '關鍵字', '키워드'],
		['売り場', 'Category', '分区', '分區', '카테고리'],
		['ジャンル', 'Genre', '类型', '類型', '장르'],
		['割引率', 'Discount', '折扣率', '折扣率', '할인율'],
		['価格', 'Price', '价格', '價格', '가격'],
		['収録時間', 'Length', '时长', '片長', '재생 시간'],
		['評価', 'Rating', '评分', '評分', '평점'],
		['並び順', 'Sort by', '排序', '排序', '정렬'],
		['すべて', 'All', '全部', '全部', '전체'],
		['指定なし', 'Any', '不限', '不限', '지정 안 함'],
		['レビューの多い順', 'Most reviewed', '评论最多', '評論最多', '리뷰 많은 순'],
		['安い順', 'Lowest price', '价格从低到高', '價格由低到高', '낮은 가격순'],
		['新しい順', 'Newest', '最新', '最新', '최신순'],
		['評価の高い順', 'Highest rated', '评分最高', '評分最高', '평점 높은 순'],
		['収録時間の長い順', 'Longest', '时长最长', '片長最長', '재생 시간 긴 순'],
		// お気に入り
		['お気に入りと最近見た作品', 'Favorites and recently viewed', '收藏与最近浏览', '收藏與最近瀏覽', '즐겨찾기와 최근 본 작품'],
		['お気に入り', 'Favorites', '收藏', '收藏', '즐겨찾기'],
		['作品の♡を押すと、ここに入ります', 'Tap ♡ on a title to save it here', '点击作品上的♡即可收藏到这里', '點擊作品上的♡即可收藏到這裡', '작품의 ♡를 누르면 여기에 저장됩니다'],
		['最近見た作品', 'Recently viewed', '最近浏览', '最近瀏覽', '최근 본 작품'],
		['新しい順に50作品まで', 'Up to 50, newest first', '按时间最多50部', '依時間最多50部', '최신순 최대 50개'],
		// 一覧
		['50音順', 'A–Z (Japanese order)', '按日文五十音排序', '依日文五十音排序', '일본어 50음순'],
		['動画のジャンル', 'Video genres', '视频类型', '影片類型', '동영상 장르'],
		['同人のジャンル', 'Doujin genres', '同人类型', '同人類型', '동인 장르'],
		['漫画のジャンル', 'Manga genres', '漫画类型', '漫畫類型', '만화 장르'],
		['ゲームのジャンル', 'Game genres', '游戏类型', '遊戲類型', '게임 장르'],
		// 作品ページ
		['サンプル動画', 'Sample video', '试看视频', '試看影片', '샘플 영상'],
		['作品の情報', 'Details', '作品信息', '作品資訊', '작품 정보'],
		['配信日', 'Release date', '上架日期', '上架日期', '배포일'],
		['出演', 'Cast', '出演', '演出', '출연'],
		['メーカー', 'Studio', '片商', '片商', '제작사'],
		['レーベル', 'Label', '厂牌', '廠牌', '레이블'],
		['レビュー', 'Reviews', '评论', '評論', '리뷰'],
		['品番', 'Product code', '番号', '番號', '품번'],
		['サンプル画像', 'Sample images', '样图', '樣圖', '샘플 이미지'],
		['価格の推移', 'Price history', '价格变化', '價格變化', '가격 추이'],
		['記録日', 'Date', '记录日期', '記錄日期', '기록일'],
		['定価', 'List price', '原价', '原價', '정가'],
		['この作品に似ている作品', 'Similar titles', '相似作品', '相似作品', '비슷한 작품'],
		['出演者・メーカー・シリーズ・ジャンルが近い順', 'Ranked by cast, studio, series and genre', '按出演者、片商、系列、类型的相似度排序', '依演出者、片商、系列、類型的相似度排序', '출연자·제작사·시리즈·장르가 가까운 순'],
		['価格が変わった日だけを表示しています(最大60日分)。', 'Only days with a price change are shown (up to 60 days).', '仅显示价格变动的日期(最多60天)。', '僅顯示價格變動的日期(最多60天)。', '가격이 바뀐 날만 표시합니다 (최대 60일).'],
		['FANZA公式のサンプル動画です(音声が出ることがあります)。', 'Official FANZA sample video (may play sound).', 'FANZA官方试看视频(可能有声音)。', 'FANZA官方試看影片(可能有聲音)。', 'FANZA 공식 샘플 영상입니다 (소리가 날 수 있습니다).'],
		// フッター
		['運営者情報', 'About us', '运营者信息', '營運者資訊', '운영자 정보'],
		['プライバシーポリシー', 'Privacy policy', '隐私政策', '隱私權政策', '개인정보 처리방침'],
		['免責事項', 'Disclaimer', '免责声明', '免責聲明', '면책 사항'],
		['広告掲載について', 'Advertising', '关于广告', '關於廣告', '광고 안내'],
		['年齢確認について', 'About age verification', '关于年龄确认', '關於年齡確認', '연령 확인 안내'],
		['お問い合わせ', 'Contact', '联系我们', '聯絡我們', '문의']
	];

	/* 数字などが入る言葉(正規表現 → 各言語の置き換え) */
	var RULES = [
		[/^([\d,]+)円$/, ['¥$1', '¥$1', '¥$1', '¥$1']],
		[/^([\d,]+)円〜$/, ['From ¥$1', '¥$1起', '¥$1起', '¥$1부터']],
		[/^\((\d+)件\)$/, ['($1)', '($1)', '($1)', '($1)']],
		[/^あと(\d+)日$/, ['$1 days left', '剩$1天', '剩$1天', '$1일 남음']],
		[/^今日まで$/, ['Ends today', '今天截止', '今天截止', '오늘 종료']],
		[/^([\d,]+)円値下げ$/, ['¥$1 off', '降价¥$1', '降價¥$1', '¥$1 인하']],
		[/^前回 ([\d,]+)円$/, ['Was ¥$1', '原¥$1', '原¥$1', '이전 ¥$1']],
		[/^今週の注目 (\d+)$/, ['Featured #$1', '本周关注 $1', '本週關注 $1', '이번 주 주목 $1']],
		[/^(\d+)本$/, ['$1', '$1部', '$1部', '$1편']],
		[/^(\d+)分$/, ['$1 min', '$1分钟', '$1分鐘', '$1분']],
		[/^(\d+)%OFF$/, ['$1% OFF', '$1% OFF', '$1% OFF', '$1% OFF']],
		[/^大当たり (\d+)%OFF$/, ['Jackpot $1% OFF', '大奖 $1% OFF', '大獎 $1% OFF', '대박 $1% OFF']],
		[/^当たり (\d+)%OFF$/, ['Win $1% OFF', '中奖 $1% OFF', '中獎 $1% OFF', '당첨 $1% OFF']],
		[/^集めた数 (\d+) \/ (\d+)$/, ['Collected $1 / $2', '已收集 $1 / $2', '已收集 $1 / $2', '모은 수 $1 / $2']],
		[/^大当たり (\d+) \/ 当たり (\d+) \/ ふつう (\d+)$/, ['Jackpot $1 / Win $2 / Normal $3', '大奖 $1 / 中奖 $2 / 普通 $3', '大獎 $1 / 中獎 $2 / 普通 $3', '대박 $1 / 당첨 $2 / 보통 $3']],
		[/^大当たり (\d+) \/ ふつう (\d+)$/, ['Jackpot $1 / Normal $2', '大奖 $1 / 普通 $2', '大獎 $1 / 普通 $2', '대박 $1 / 보통 $2']],
		[/^引いた回数 (\d+)回 \/ 大当たり (\d+)回$/, ['Pulls: $1 / Jackpots: $2', '抽取次数 $1 / 大奖 $2次', '抽取次數 $1 / 大獎 $2次', '뽑은 횟수 $1회 / 대박 $2회']],
		[/^出演:(.+)$/, ['Cast: $1', '出演:$1', '演出:$1', '출연: $1']],
		[/^サークル:(.+)$/, ['Circle: $1', '社团:$1', '社團:$1', '서클: $1']],
		[/^メーカー:(.+)$/, ['Maker: $1', '厂商:$1', '廠商:$1', '메이커: $1']],
		[/^ブランド:(.+)$/, ['Brand: $1', '品牌:$1', '品牌:$1', '브랜드: $1']],
		[/^出版社:(.+)$/, ['Publisher: $1', '出版社:$1', '出版社:$1', '출판사: $1']],
		[/^([\d,]+)円以下$/, ['Under ¥$1', '¥$1以下', '¥$1以下', '¥$1 이하']],
		[/^(\d+)分以上$/, ['$1+ min', '$1分钟以上', '$1分鐘以上', '$1분 이상']],
		[/^(\d+)%以上$/, ['$1%+', '$1%以上', '$1%以上', '$1% 이상']],
		[/^★([\d.]+)以上$/, ['★$1+', '★$1以上', '★$1以上', '★$1 이상']],
		[/^前回より安くなった作品\((.+)更新\)$/, ['Cheaper than last time (updated $1)', '比上次更便宜的作品($1更新)', '比上次更便宜的作品($1更新)', '지난번보다 싸진 작품 ($1 갱신)']],
		[/^(.+)の今日の値下げ・セール$/, ["Today's price drops and sales: $1", '$1 今日降价与特卖', '$1 今日降價與特賣', '$1 오늘의 가격 인하·세일']]
	];

	var IDX = { en: 1, 'zh-CN': 2, 'zh-TW': 3, ko: 4 };
	var MAP = {};
	ROWS.forEach(function (r) { MAP[r[0]] = r; });

	/* このブラウザで選ばれた言語(未選択なら ja) */
	function current() {
		try { return localStorage.getItem(KEY) || 'ja'; } catch (e) { return 'ja'; }
	}

	/* ブラウザの言語から、おすすめする言語(日本語なら null) */
	function suggested() {
		var l = (navigator.languages && navigator.languages[0]) || navigator.language || 'ja';
		l = l.toLowerCase();
		if (l.indexOf('ja') === 0) return null;
		if (l.indexOf('zh') === 0) return (l.indexOf('tw') > 0 || l.indexOf('hk') > 0 || l.indexOf('hant') > 0) ? 'zh-TW' : 'zh-CN';
		if (l.indexOf('ko') === 0) return 'ko';
		return 'en';
	}

	function tr(ja, lang) {
		var i = IDX[lang];
		if (!i) return null;
		if (MAP[ja]) return MAP[ja][i];
		for (var k = 0; k < RULES.length; k++) {
			if (RULES[k][0].test(ja)) return ja.replace(RULES[k][0], RULES[k][1][i - 1]);
		}
		return null;
	}

	var ORIG = new WeakMap();
	var ATTRS = ['placeholder', 'aria-label', 'title'];

	function applyText(node, lang) {
		var ja = ORIG.has(node) ? ORIG.get(node) : node.nodeValue;
		var key = ja.trim();
		if (!key) return;
		var t = lang === 'ja' ? null : tr(key, lang);
		if (t !== null && t !== undefined) {
			if (!ORIG.has(node)) ORIG.set(node, ja);
			node.nodeValue = ja.replace(key, t);
		} else if (ORIG.has(node)) {
			node.nodeValue = ORIG.get(node);
		}
	}

	function applyEl(el, lang) {
		ATTRS.forEach(function (a) {
			if (!el.hasAttribute(a)) return;
			var store = 'data-ja-' + a;
			var ja = el.getAttribute(store) || el.getAttribute(a);
			var t = lang === 'ja' ? null : tr(ja.trim(), lang);
			if (t) {
				if (!el.hasAttribute(store)) el.setAttribute(store, ja);
				el.setAttribute(a, t);
			} else if (el.hasAttribute(store)) {
				el.setAttribute(a, ja);
			}
		});
	}

	function walk(root, lang) {
		if (root.nodeType === 3) { applyText(root, lang); return; }
		if (root.nodeType !== 1 || root.closest('script,style,.fz-lang-menu,[data-no-tr]')) return;
		applyEl(root, lang);
		var w = document.createTreeWalker(root, NodeFilter.SHOW_TEXT | NodeFilter.SHOW_ELEMENT, {
			acceptNode: function (n) {
				if (n.nodeType === 1) {
					return n.matches('script,style,.fz-lang-menu,[data-no-tr]') ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_ACCEPT;
				}
				return /[\u3040-\u30ff\u4e00-\u9fff円]/.test(ORIG.has(n) ? ORIG.get(n) : n.nodeValue) ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_SKIP;
			}
		});
		var n;
		while ((n = w.nextNode())) {
			if (n.nodeType === 3) applyText(n, lang); else applyEl(n, lang);
		}
	}

	var observer = null;
	function setLang(lang, save) {
		if (save) {
			try { localStorage.setItem(KEY, lang); } catch (e) {}
		}
		document.documentElement.lang = lang === 'ja' ? 'ja' : lang;
		walk(document.body, lang);
		updateButton(lang);
		if (lang !== 'ja' && !observer && window.MutationObserver) {
			// お気に入り・ガチャなど、あとから表示される部分も置き換える
			observer = new MutationObserver(function (list) {
				var l = current();
				if (l === 'ja') return;
				observer.disconnect();
				list.forEach(function (m) { m.addedNodes.forEach(function (nd) { walk(nd, l); }); });
				observer.observe(document.body, { childList: true, subtree: true });
			});
			observer.observe(document.body, { childList: true, subtree: true });
		}
	}

	/* ボタンとメニュー */
	var NOTE = {
		en: 'Titles and genres stay in Japanese. Some FANZA services may not be available outside Japan.',
		'zh-CN': '作品名和类型保持日文。部分FANZA服务可能无法在日本境外使用。',
		'zh-TW': '作品名和類型保持日文。部分FANZA服務可能無法在日本境外使用。',
		ko: '작품명과 장르는 일본어로 표시됩니다. 일부 FANZA 서비스는 일본 밖에서 이용하지 못할 수 있습니다.'
	};
	var wrap, btn, menu, note;

	function label(lang) {
		return lang === 'ja' ? 'JA' : (lang === 'en' ? 'EN' : (lang === 'ko' ? 'KO' : (lang === 'zh-CN' ? '简' : '繁')));
	}

	function updateButton(lang) {
		if (!btn) return;
		btn.querySelector('.fz-lang-code').textContent = label(lang);
		menu.querySelectorAll('[data-lang]').forEach(function (b) {
			b.setAttribute('aria-current', b.getAttribute('data-lang') === lang ? 'true' : 'false');
		});
		note.textContent = NOTE[lang] || '';
		note.hidden = lang === 'ja';
	}

	function build(host) {
		wrap = document.createElement('div');
		wrap.className = 'fz-lang';
		wrap.setAttribute('data-no-tr', '');
		btn = document.createElement('button');
		btn.type = 'button';
		btn.className = 'fz-lang-btn';
		btn.setAttribute('aria-haspopup', 'true');
		btn.setAttribute('aria-expanded', 'false');
		btn.setAttribute('aria-label', 'Language / 言語');
		btn.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15 15 0 0 1 0 20M12 2a15 15 0 0 0 0 20"/></svg><span class="fz-lang-code"></span>';
		menu = document.createElement('div');
		menu.className = 'fz-lang-menu';
		menu.hidden = true;
		LANGS.forEach(function (l) {
			var b = document.createElement('button');
			b.type = 'button';
			b.setAttribute('data-lang', l[0]);
			b.lang = l[0];
			b.textContent = l[1];
			b.addEventListener('click', function () {
				setLang(l[0], true);
				close();
				hideSuggest();
			});
			menu.appendChild(b);
		});
		note = document.createElement('p');
		note.className = 'fz-lang-note';
		menu.appendChild(note);
		wrap.appendChild(btn);
		wrap.appendChild(menu);
		host.appendChild(wrap);
		btn.addEventListener('click', function () {
			if (menu.hidden) open(); else close();
		});
		document.addEventListener('click', function (e) {
			if (!wrap.contains(e.target)) close();
		});
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape') close();
		});
	}

	function open() { menu.hidden = false; btn.setAttribute('aria-expanded', 'true'); }
	function close() { menu.hidden = true; btn.setAttribute('aria-expanded', 'false'); }

	/* 日本語以外のブラウザには、最初に一度だけ切り替えをすすめる(自動では切り替えない) */
	var SUGGEST = {
		en: ['Read this site in English?', 'Switch to English', 'No thanks'],
		'zh-CN': ['要用简体中文浏览本站吗?', '切换到简体中文', '不用了'],
		'zh-TW': ['要用繁體中文瀏覽本站嗎?', '切換到繁體中文', '不用了'],
		ko: ['이 사이트를 한국어로 보시겠어요?', '한국어로 보기', '괜찮아요']
	};
	var bar = null;
	function hideSuggest() {
		if (bar) { bar.remove(); bar = null; }
		try { localStorage.setItem(KEY + '_asked', '1'); } catch (e) {}
	}
	function suggest() {
		var s = suggested();
		var asked = false;
		try { asked = !!localStorage.getItem(KEY) || !!localStorage.getItem(KEY + '_asked'); } catch (e) { asked = true; }
		if (!s || asked || !SUGGEST[s]) return;
		bar = document.createElement('div');
		bar.className = 'fz-lang-suggest';
		bar.setAttribute('data-no-tr', '');
		bar.lang = s;
		bar.innerHTML = '<span></span><button type="button" class="fz-lang-yes"></button><button type="button" class="fz-lang-no"></button>';
		bar.querySelector('span').textContent = SUGGEST[s][0];
		bar.querySelector('.fz-lang-yes').textContent = SUGGEST[s][1];
		bar.querySelector('.fz-lang-no').textContent = SUGGEST[s][2];
		bar.querySelector('.fz-lang-yes').addEventListener('click', function () { setLang(s, true); hideSuggest(); });
		bar.querySelector('.fz-lang-no').addEventListener('click', hideSuggest);
		document.body.appendChild(bar);
	}

	function init() {
		var host = document.querySelector('.site-header .container');
		if (host) build(host);
		// 年齢確認の画面にも同じボタンを出す
		var gate = document.querySelector('.age-gate-box');
		if (gate) {
			var g = document.createElement('div');
			g.className = 'fz-lang-gate';
			g.setAttribute('data-no-tr', '');
			LANGS.forEach(function (l) {
				var b = document.createElement('button');
				b.type = 'button';
				b.lang = l[0];
				b.textContent = l[1];
				b.addEventListener('click', function () { setLang(l[0], true); hideSuggest(); });
				g.appendChild(b);
			});
			gate.insertBefore(g, gate.firstChild);
		}
		var lang = current();
		if (lang !== 'ja') setLang(lang, false); else updateButton('ja');
		suggest();
	}

	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();

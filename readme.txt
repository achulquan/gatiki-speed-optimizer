=== Gatiki Speed Optimizer ===
Phien ban: 1.2.0

Plugin tu kiem tra ban moi tu https://github.com/achulquan/gatiki-speed-optimizer/releases
Khi co ban moi, trang Plugin trong WP-Admin se tu hien nut "Cap nhat ngay".

Plugin toi uu toc do gon nhe, viet rieng de thay the LiteSpeed Cache tren site
vientamlyhocnhanvan.com sau su co: tinh nang "Ket hop JS" cua LiteSpeed Cache da
lam hong script phan trang khoa hoc cua Tutor LMS (loi "tutor_esc_attr is not
defined"), khien khach khong bam duoc sang Trang 2 / Trang 3.

TINH NANG
- Cache toan trang (file HTML) cho khach chua dang nhap, tu loai tru trang gio
  hang / thanh toan / tai khoan / moi khach da dang nhap.
- Cache header (Expires) cho anh/CSS/JS/font qua .htaccess.
- Tat bot Heartbeat API va script kiem tra emoji ma WordPress tu tai.
- Gioi han so ban revision luu cho moi bai viet.
- Cong cu don database: xoa revision cu, binh luan spam/thung rac, transient het han.
- Nen GZIP cho HTML/CSS/JS/JSON qua .htaccess.
- Don bot the thua trong head (RSD, wlwmanifest, shortlink, REST API link, so phien ban WordPress).
- Preconnect toi cac domain ngoai (font, CDN...) de giam do tre ket noi.
- Tuy chon tat XML-RPC de giam traffic rac tu bot do quet.
- Tu "ham nong" lai cache trang chu + bai vua sua ngay sau khi xoa cache.

CO Y KHONG LAM
Plugin nay KHONG gop, nen hay tri hoan (defer) file JS/CSS cua theme va plugin
khac. Day chinh la tinh nang da gay loi Tutor LMS ke tren.

CAI DAT
1. Vao WP-Admin > Plugin > Cai moi > Tai plugin len, chon file .zip.
2. Kich hoat plugin.
3. Vao Cai dat > Gatiki Speed de bat/tat tung tinh nang va kiem tra cache.

LUU Y
- Nen tat (hoac go) LiteSpeed Cache truoc khi dung song song.
- Neu doi giao dien/noi dung ma chua thay cap nhat o ngoai, bam nut "Xoa cache ngay".

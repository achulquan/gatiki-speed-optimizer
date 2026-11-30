=== Gatiki Speed Optimizer ===
Phiên bản: 1.3.1

Plugin tự kiểm tra bản mới từ https://github.com/achulquan/gatiki-speed-optimizer/releases
Khi có bản mới, trang Plugin trong WP-Admin sẽ tự hiện nút "Cập nhật ngay".

Plugin tối ưu tốc độ gọn nhẹ, viết riêng để thay thế LiteSpeed Cache trên site
vientamlyhocnhanvan.com sau sự cố: tính năng "Kết hợp JS" của LiteSpeed Cache đã
làm hỏng script phân trang khoá học của Tutor LMS (lỗi "tutor_esc_attr is not
defined"), khiến khách không bấm được sang Trang 2 / Trang 3.

TÍNH NĂNG
- Cache toàn trang (file HTML) cho khách chưa đăng nhập, tự loại trừ trang giỏ
  hàng / thanh toán / tài khoản / mọi khách đã đăng nhập, để không bao giờ hiện
  nhầm dữ liệu của người khác.
- Cache header (Expires) cho ảnh/CSS/JS/font qua .htaccess, giúp trình duyệt
  không tải lại file tĩnh ở lần truy cập sau. Tắt mặc định, tự bật khi bạn chọn.
- Tắt bớt Heartbeat API và script kiểm tra emoji mà WordPress tự tải.
- Giới hạn số bản revision lưu cho mỗi bài viết.
- Công cụ dọn database: xoá revision cũ, bình luận spam/thùng rác, transient
  hết hạn.
- Nén GZIP cho HTML/CSS/JS/JSON qua .htaccess.
- Dọn bớt thẻ thừa trong <head> (RSD, wlwmanifest, shortlink, REST API link,
  số phiên bản WordPress).
- Preconnect tới các domain ngoài (font, CDN...) để giảm độ trễ kết nối.
- Tuỳ chọn tắt XML-RPC để giảm traffic rác từ bot dò quét.
- Tự "hâm nóng" lại cache trang chủ + bài vừa sửa ngay sau khi xoá cache, để
  khách truy cập đầu tiên sau khi admin sửa bài không phải chờ tạo cache mới.
- Tự hâm nóng cache trang chủ mỗi 15 phút qua WP-Cron, cache gần như không bao
  giờ "nguội".
- Tự tạo thêm bản .webp (nhẹ hơn 25-35%) cho ảnh tải lên mới, kèm .htaccess tự
  phục vụ .webp cho trình duyệt hỗ trợ.
- Công cụ dò và dọn các bản cài "Gatiki Speed Optimizer" cũ hơn còn sót lại
  (ví dụ cài tay trước khi có cơ chế tự cập nhật), ngay trong trang Cài đặt.
- Mục "Chẩn đoán cập nhật tự động" trong trang Cài đặt: hiện rõ có kết nối
  được tới GitHub không, bản mới nhất là gì, vì sao chưa thấy nút cập nhật.

CỐ Ý KHÔNG LÀM
Plugin này KHÔNG gộp, nén hay trì hoãn (defer) file JS/CSS của theme và plugin
khác. Đây chính là tính năng đã gây lỗi Tutor LMS kể trên — muốn tăng tốc thêm
theo hướng này cần test kỹ riêng cho từng plugin, không nên bật đại trà.

CÀI ĐẶT
1. Vào WP-Admin → Plugin → Cài mới → Tải plugin lên, chọn file .zip này.
2. Kích hoạt plugin.
3. Vào Cài đặt → Gatiki Speed để bật/tắt từng tính năng và kiểm tra cache.

LƯU Ý
- Nên tắt (hoặc gỡ) LiteSpeed Cache trước khi dùng song song, tránh 2 lớp cache
  chồng nhau gây khó debug khi có lỗi.
- Nếu đổi giao diện/nội dung mà chưa thấy cập nhật ở ngoài, bấm nút "Xoá cache
  ngay" trong trang cài đặt hoặc trên thanh admin bar.

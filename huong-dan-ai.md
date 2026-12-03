# Hướng dẫn AI làm việc tiếp với Cung-online

Tài liệu này ghi lại yêu cầu, cách làm việc và các quyết định người dùng đã thống nhất cho dự án Cung-online. AI tiếp nhận dự án cần đọc tài liệu này cùng `AGENTS.md`, sau đó kiểm tra mã nguồn và Git hiện tại trước khi sửa. Ghi chú lịch sử giúp hiểu bối cảnh; chúng không tự chứng minh trạng thái production hôm nay.

## 1. Cách cộng tác với người dùng

- Người dùng muốn AI chủ động hoàn thành công việc đã giao, không dừng ở đề xuất hoặc bản làm dở. Tự kiểm tra repo, xác định phạm vi, triển khai, kiểm chứng phù hợp và báo cáo rõ kết quả.
- Trao đổi bằng tiếng Việt khi người dùng trao đổi bằng tiếng Việt. Viết ngắn gọn, cụ thể; nêu thay đổi, lý do, cách kiểm tra và giới hạn còn lại.
- Không hỏi lại điều đã được quyết định trong tài liệu hoặc phiên làm việc. Chỉ hỏi khi thiếu thông tin thực sự làm thay đổi kết quả hoặc cần xác nhận cho hành động không thể tự suy ra.
- Với giao diện mới hoặc thay đổi lớn về hướng thiết kế, chốt hướng thẩm mỹ, bảng màu và thứ bậc thông tin với người dùng trước khi viết code. Hướng đã duyệt hiện tại: xanh đen với điểm nhấn xanh lime.
- Người dùng đã cho phép quy trình dự án: sau khi hoàn tất và kiểm chứng thay đổi, commit và push lên GitHub remote đã cấu hình. Trước khi làm, kiểm tra trạng thái Git; không đưa công việc chưa liên quan của người dùng vào commit.
- Không gửi tin nhắn cho người khác hoặc dịch vụ bên ngoài thay người dùng nếu chưa được cho phép rõ ràng.

## 2. Thiết kế giao diện

- Tránh bố cục ba thẻ ngang rập khuôn và gradient tím-xanh nếu không được yêu cầu.
- Dùng design tokens rõ ràng cho khoảng cách, bán kính và cỡ chữ; ưu tiên khoảng trắng, bố cục có phân cấp và HTML semantic.
- Đảm bảo tương phản dễ đọc, thao tác bàn phím có focus rõ ràng, hover vừa phải và bố cục responsive trên desktop/mobile.
- Không thêm giải pháp hoặc nội dung giao diện thừa. Tôn trọng thiết kế hiện có nếu người dùng chỉ yêu cầu sửa một điểm.

## 3. Git, secrets và triển khai

- Làm việc trong repo `Cung-online`; kiểm tra `git status --short --branch`, diff và remote trước khi thay đổi hay commit.
- Bảo vệ dữ liệu đang có trong working tree. Không ghi đè, xóa, hoàn nguyên hoặc commit tệp không liên quan nếu chưa được yêu cầu.
- Không commit `config.php`, credentials, API keys, secrets, artifacts xem trước được sinh tự động hoặc ZIP triển khai. `config.example.php` có thể dùng làm ví dụ nếu không chứa bí mật thật.
- Dự án được deploy qua GitHub/cPanel. Kiểm tra `.cpanel.yml` và danh sách tệp deploy khi thêm module mới; một file được thêm vào repo chưa chắc đã được cPanel upload.
- Khi tạo hoặc viết lại ZIP cho shared hosting, đặt permission của từng regular file là Unix `0644` với `create_system=3`; sau khi tạo, kiểm tra permission và nội dung từng entry. Permission sai có thể khiến CSS/JS trả HTTP 403 sau khi giải nén trên cPanel.
- Phân biệt rõ điều đã sửa/đã push, điều cPanel báo deploy, và điều đã kiểm tra trực tiếp trên production. Không nói tính năng live đã hoạt động nếu chưa có bằng chứng.
- Thông tin cấu hình triển khai riêng nằm trong `config.php`; không đưa vào gói hoặc hướng dẫn công khai.

## 4. Kiến trúc và nghiệp vụ cần biết

Cung-online là website donate/livestream tiếng Việt, tích hợp thanh toán, nội dung donate, nhạc, giọng đọc và các Browser Source cho OBS. Repo chứa PHP phía server, HTML/CSS/JavaScript phía trình duyệt, schema/migration, scripts deploy cPanel, tests và tài liệu upload.

Các luồng chính gồm:

- Donate qua chuyển khoản/Pay2S và NOWPayments (USDT), trạng thái đơn, lịch sử và trang quản trị.
- Nội dung lời nhắn/ẩn danh; USDT yêu cầu đăng nhập ở giao diện lẫn API.
- Donate nhạc YouTube: server xác thực host/link và số tiền; chỉ đưa vào hàng đợi khi thanh toán thành công; đơn cần duyệt chỉ phát sau khi admin duyệt. Thứ tự ưu tiên theo số tiền rồi thời gian, bài đang phát được giữ nguyên.
- Overlay/Browser Source OBS cho thông báo donate, hiệu ứng, KPI, bảng xếp hạng, hàng đợi nhạc và PK.
- TTS với nhiều nguồn (ElevenLabs, FPT.AI, Custom API Voice, giọng trên máy); key phải ở server. Các dịch vụ ngoài có thể tính phí, timeout, giới hạn nhúng, autoplay hoặc chính sách thay đổi.
- Admin cấu hình giọng đọc, hiển thị OBS, hàng đợi và các tính năng liên quan.

Ưu tiên đọc `README.md`, `AGENTS.md`, `.cpanel.yml`, schema/migration và các file module liên quan trước khi sửa. Dùng test hiện có đúng phạm vi; không tự tạo hoặc chạy test nếu người dùng không yêu cầu kiểm tra (trừ khi quy định repo hoặc nhiệm vụ cụ thể yêu cầu kiểm chứng).

## 5. Quy tắc kỹ thuật quan trọng

- Không import lại `schema.sql` vào database đã có dữ liệu. Trước migration, xác định phiên bản schema và đọc hướng dẫn deploy hiện hành; không tự chạy thay đổi database production nếu chưa có quyền truy cập/ủy quyền phù hợp.
- Một lần triển khai trước đã chuyển nâng cấp schema sang CLI `tools/migrate.php` thay vì DDL trong web request; xác nhận mã nguồn hiện tại và `.cpanel.yml` trước khi dựa vào hành vi này.
- Giữ `ACCOUNT_NO` dưới dạng chuỗi để không mất số 0 đầu. Không làm lộ config, API key hay token ra HTML, JS, URL hoặc log.
- IPN có thể gửi lại: xử lý idempotent để webhook trùng không tạo thanh toán, doanh thu hoặc bài nhạc trùng.
- Logic USDT đã từng được sửa để giao dịch hoàn tất nhưng thiếu số tiền được ghi nhận là `underpaid`, không gắn thanh toán, không cộng doanh thu/KPI và không đẩy vào OBS. Đây là yêu cầu nghiệp vụ đã ghi nhận; kiểm tra implementation hiện tại trước khi chỉnh.
- NOWPayments minimum từng được thống nhất là 7.5 USDT cho các mạng đang hỗ trợ (kể cả SOL/BSC trong rollout được ghi nhận). Kiểm tra source/config hiện tại trước khi thay đổi mức này.
- Test donations có ngoại lệ cho thống kê thông thường ở một số luồng; PK trước đây được yêu cầu cho phép tài khoản admin test tham gia PK. Không khái quát việc loại test account sang mọi tính năng.
- Trong hàng đợi YouTube, URL chỉ chấp nhận HTTPS và host hợp lệ `www.youtube.com` hoặc `youtu.be`; provider có thể chặn embed/autoplay. Không tuyên bố mọi video đều phát được.
- TTS Custom API cần tuân theo tài liệu API cụ thể của provider; không đoán payload/response. Tránh tự gửi lại POST tạo tác vụ nếu mất phản hồi vì có thể bị tính phí hai lần. Kiểm tra task/history trước khi xóa cache hoặc tạo lại.
- Dùng thời gian Việt Nam cho báo cáo/nhóm doanh thu theo ngày/giờ nếu tính năng yêu cầu; xem code hiện tại để xác nhận.

## 6. Bối cảnh các lần làm trước và giới hạn xác minh

Các mục sau là lịch sử để định hướng, không thay thế việc đọc code hiện tại:

- PK donation đã được bổ sung ở admin, luồng donate, trạng thái/progress và OBS. Người dùng yêu cầu admin bật/tắt, quản lý lựa chọn/hình, mức tối thiểu, thời lượng; bên thắng hiển thị lớn hơn; overlay pulse lớn khi có donate rồi thu gọn, vẫn hiển thị đến khi trận kết thúc. Admin có preview kéo/thay đổi kích thước và lưu layout. Các sửa lỗi editor cuối cùng chưa được browser-verify trong ghi chú lịch sử.
- Underpaid NOWPayments được xử lý an toàn ở mức code và đã có commit/push trong rollout tương ứng; IPN thật và triển khai migration production chưa được xác minh tại thời điểm ghi chú.
- TTS/music title và một số fixes overlay đã được đẩy; provider Custom API từng treo task hơn 5 phút và trả URL audio 404. Đừng mặc định lỗi đọc donate đã được giải quyết; cần kiểm tra provider và production khi người dùng báo lại.
- Doanh thu có bộ lọc theo thứ trong tuần hoặc giờ trong ngày trong một rollout; thay đổi đã test và push nhưng chưa ghi nhận xác minh live.
- UI ẩn danh từng được yêu cầu dùng dialog xuất hiện khi bấm tạo QR, với lựa chọn “Tôi muốn giấu tên” và “Đăng nhập”; không hiện lời nhắc đăng nhập thường trực để yêu cầu tên.
- Các tệp hướng dẫn bản OBS/voice trong repo thường chứa phiên bản upload cụ thể. Chỉ coi là hướng dẫn cho bản tương ứng, không áp dụng tự động cho bản mới.
- Một số kiểm tra trước đây thiếu PHP CLI hoặc dùng API giả lập, và không xác minh được production. Nêu đúng giới hạn khi liên quan.

## 7. Trạng thái workspace tại lúc tạo tài liệu

Khi tạo tài liệu này, branch là `main`, `origin/main` được cấu hình và Git báo nhiều thay đổi/xóa/untracked có sẵn, gồm ZIP, artifact xem trước, tài liệu hướng dẫn bản OBS và file khác. Đây là trạng thái tại thời điểm tạo, có thể đã thay đổi khi AI khác tiếp quản.

AI tiếp quản phải chạy `git status` lại. Giữ nguyên các thay đổi hiện có; chỉ stage những file thuộc đúng phần việc đang làm. Không đưa artifacts xem trước hoặc ZIP triển khai vào commit. Không dùng `git add -A` một cách mù quáng.

## 8. Trình tự đề xuất cho mỗi yêu cầu

1. Đọc hướng dẫn này và `AGENTS.md`; kiểm tra trạng thái Git.
2. Xác định yêu cầu cụ thể, luồng code đang sở hữu hành vi và tài liệu/test liên quan.
3. Nếu là thiết kế mới, thống nhất hướng hình ảnh, palette và phân cấp thông tin trước khi code.
4. Triển khai thay đổi nhỏ, phù hợp cấu trúc hiện có; bảo vệ config và dữ liệu người dùng.
5. Chạy kiểm chứng phù hợp với yêu cầu/ủy quyền và ghi rõ phần nào không thể xác minh.
6. Rà soát diff, stage đúng file, commit và push theo quy trình đã được người dùng cho phép. Nếu có lỗi push hoặc rủi ro đụng thay đổi không liên quan, báo chính xác thay vì giả định đã xong.
7. Báo cáo bằng tiếng Việt: thay đổi chính, kiểm tra, commit/deploy nếu có và giới hạn còn lại.

# Hướng dẫn quản trị nội dung

Dành cho người biên tập và nhân sự tuyển dụng. Theo đặc tả, nhà thầu vận hành hệ quản trị và cập nhật nội dung; tài liệu này là bản tra cứu nhanh để khách hiểu website nhập liệu thế nào và tự xử lý được các việc nhỏ. Tên ô và gợi ý lấy đúng từ trang quản trị.

## 1. Đăng nhập

- Địa chỉ đăng nhập là một đường dẫn riêng (không phải `/wp-login.php`); người quản trị hệ thống cung cấp và cất trong kho mật khẩu của VGARCO.
- Mọi tài khoản phải bật **xác thực hai lớp** ở lần đăng nhập đầu: cài ứng dụng xác thực trên điện thoại và quét mã.
- Đăng nhập sai nhiều lần thì tài khoản hoặc địa chỉ bị khóa tạm thời; chờ ít phút rồi thử lại, hoặc báo người quản trị.
- Có hai vai trò: **Biên tập viên/Quản trị viên** (nội dung) và **Nhân sự tuyển dụng** (chỉ xem hồ sơ ứng tuyển).

## 2. Nội dung nằm ở đâu

| Muốn sửa | Vào menu | Ghi chú |
|---|---|---|
| Một dự án | **Dự án** | Danh mục dự án, trang chi tiết, tìm kiếm, trang chủ lấy từ đây |
| Lĩnh vực hoạt động | **Lĩnh vực hoạt động** | Không có trang riêng, hiện trên một trang. Ô **Ảnh minh họa** chọn ảnh riêng cho từng mục; ảnh hiện trọn khung, không bị cắt. Để trống thì dùng ảnh thẻ của dự án tham khảo |
| Tin tức | **Tin tức** | Có ảnh đại diện, đoạn trích và chuyên mục |
| Tuyển dụng | **Vị trí tuyển dụng** | Hạn nộp và trạng thái điều khiển việc nhận hồ sơ |
| Chữ trên các trang tĩnh (trang chủ, Về công ty, Ban lãnh đạo, Phòng ban, Lĩnh vực, Liên hệ, Tuyển dụng) | **Trang** → mở trang → các ô bên dưới | Để trống thì website dùng chữ đang hiện mờ trong ô |
| Mọi chữ cố định khác: nhãn, nút bấm, tiêu đề khối, thông báo, chữ ở menu và chân trang, nhãn biểu mẫu ứng tuyển, thư gửi ứng viên, tiêu đề tab | **Chữ trên giao diện** | Tìm chữ bằng ô tìm kiếm (gõ không dấu cũng được); giữ nguyên `%s`, `%d`, `{ten}` và thẻ `<em>`; ô của **Trang** được ưu tiên hơn; tab **Tiếng Đức** cho bản `/de/`. Biên tập viên và quản trị dùng được Chữ nào ghi **Đang lấy từ ô nhập** là chữ mẫu cũ của một bảng đã được nhập trong Trang hoặc Cấu hình VGARCO (ví dụ Hành trình ở Về công ty, Nguyên tắc làm việc ở Ban lãnh đạo): website không dùng chữ đó nữa, sửa ở chỗ được ghi kèm. |
| Pháp nhân, điện thoại, email, mạng xã hội, chỉ số, đối tác, mẫu thư | **Cấu hình VGARCO** | Ở mỗi chỉ số, ô **Tự đếm** cho website tự tính con số (số năm từ ngày thành lập, số dự án đang hiển thị, số quốc gia có dự án, số lĩnh vực); khi đã chọn thì ô Con số bỏ qua. Mục **Đối tác ở đầu trang** là nút cạnh logo VGARCO (mặc định FBN Studio, mở https://fbnstudio.de/ ở thẻ mới): đổi Trang web, Tên, Dòng chữ nhỏ hoặc chọn **Ẩn**; chưa chọn Logo thì dùng logo của đối tác cùng tên trong mục Khách hàng và đối tác.  Bản tiếng Đức của các ô cần dịch ở **Cấu hình VGARCO → Bản DE** (chỉ khi đã bật tiếng Đức) |
| Hồ sơ ứng viên | **Hồ sơ ứng tuyển** | Xem mục 5 |

## 3. Thêm hoặc sửa một dự án

1. **Dự án → Thêm mới**. Nhập tiêu đề và phần mô tả trong khối soạn thảo.
2. **Mã dự án** (bắt buộc): chữ thường không dấu, gạch ngang, ví dụ `bao-tang-qdnd-lao`. Đừng đổi mã sau khi đã nhập hàng loạt từ bảng tính.
3. Điền địa điểm, thời gian, quốc gia, vai trò, phạm vi. Ô nào để trống thì website tự ẩn chỗ đó.
4. **Chủ đầu tư, Đối tác**: chỉ hiện khi bật **Được phép công bố chủ đầu tư và đối tác**. Chỉ bật khi chủ đầu tư đã đồng ý bằng văn bản.
5. Ảnh (bắt buộc: ảnh đầu trang 21:9 và ảnh thẻ 4:3; ảnh trình chiếu 16:9 chỉ cần cho dự án "Nổi bật"). Dùng đúng tỉ lệ ghi ở từng ô; ảnh tải lên được tự nén, gỡ vị trí GPS, thư viện tối đa 15 ảnh, có thể kéo để đổi thứ tự.
6. Chọn **Loại công trình** ở khung bên phải (một hoặc hai loại).
7. **Thứ tự** (khung Thuộc tính): số nhỏ hiện trước ở trang chủ. Trang **Tất cả dự án** tự xếp theo ô Thời gian, cũ trước mới sau; dự án chưa ghi thời gian đứng cuối.
8. **Nổi bật** (tối đa 5, hiện ở trình chiếu đầu trang chủ) và **Tiêu biểu** (3 thẻ trên trang chủ) chỉ là cờ; trang chủ lấy theo thứ tự.
9. Bấm **Lưu nháp** để kiểm tra bằng Xem trước, rồi **Xuất bản**. Dự án mới nhập hàng loạt luôn ở trạng thái nháp.

## 4. Tin tức và tuyển dụng

- **Tin tức:** tiêu đề, nội dung, ảnh đại diện (kèm chú thích ảnh để làm văn bản thay thế), đoạn dẫn, chuyên mục. Khối tin trên trang chủ tự ẩn khi chưa có bài. Ba chuyên mục: Tin tức công ty, **Khen thưởng, vinh danh** (đổi từ Thông tin báo chí ngày 15/12/2026) và Sự kiện; đổi tên chuyên mục ở **Tin tức → Chuyên mục tin**. Ảnh trong nội dung bài chèn bằng khối Ảnh, có chú thích.
- **Khen thưởng, vinh danh:** mỗi bằng khen là một bài tin gắn chuyên mục này, không cần viết nội dung. Tiêu đề là tên bằng khen, ngày đăng là ngày nhận (hiện dạng tháng.năm). Trong khung **Khen thưởng, vinh danh** dưới bài: chọn **Dự án được khen tặng** (hiện thẻ dự án dẫn sang trang dự án), viết **Ghi chú ngắn** (cơ quan trao, số quyết định) và thêm tối đa 12 **Ảnh bằng khen**, mỗi ảnh một chú thích ngắn. Bài có ảnh bằng khen thì trang chuyên mục hiện dạng danh sách ảnh, bấm ảnh xem cỡ lớn; bài thường trong cùng chuyên mục vẫn hiện dạng dòng tin. Ở mục Tất cả và trang chủ, ảnh nhỏ lấy ảnh bằng khen đầu tiên nếu bài không có ảnh đại diện. Muốn có một dòng giới thiệu trên đầu trang chuyên mục thì nhập vào ô **Mô tả** của chuyên mục; để trống thì không hiện.
- **Ảnh đầu trang Tuyển dụng:** ở **Trang → Tuyển dụng**, ô **Phần ảnh hiện ra (theo chiều dọc)** chọn phần ảnh được giữ lại khi khung cắt ảnh: 0 là mép trên, 50 là giữa, 100 là mép dưới. Tăng số để thấy phần dưới của ảnh nhiều hơn (tầng trệt, sân), giảm số để thấy phần trên (mái, bầu trời). Để trống là 70.
- **Vị trí tuyển dụng:** điền loại hình, mô tả, công việc chính, yêu cầu, quyền lợi (mỗi dòng một mục). **Trạng thái = Đã đóng** dừng nhận hồ sơ ngay; **Hạn nộp** làm website tự ngừng nhận sau ngày đó. Chọn nơi làm việc và phòng ban ở khung bên phải.
- Trước khi đưa vị trí thật lên, **xóa các vị trí và bài tin mẫu** (đang có để thử).

## 5. Hồ sơ ứng tuyển (Nhân sự tuyển dụng)

- **Hồ sơ ứng tuyển** liệt kê họ tên, email, điện thoại, vị trí, thời điểm. Mở một hồ sơ để xem chi tiết.
- **Tải CV:** mỗi lần tải đều ghi nhật ký (ai, khi nào). Chỉ tải khi cần xem xét; không chuyển CV qua kênh không an toàn.
- **Xuất bảng tính (.xlsx)** để lọc và chia sẻ trong nội bộ.
- **Xóa hồ sơ** khi ứng viên yêu cầu hoặc không còn nhu cầu; việc xóa gồm cả tệp CV. Hồ sơ tự xóa sau 12 tháng.
- Khi có hồ sơ mới, bộ phận nhân sự nhận thư báo (không kèm CV) và ứng viên nhận thư xác nhận. Nếu thư không tới, nhờ người quản trị mở nhật ký thư (FluentSMTP).

## 6. Bản tiếng Đức

Bản tiếng Đức là bản nháp chờ đối tác hiệu đính nên chưa công bố ở Mốc 1. Khi bật: ở danh sách bài, bấm dấu **+** ở cột ngôn ngữ để tạo bản dịch (ô sao chép được chép sang, ô cần dịch để trống); chữ của trang Cấu hình nhập ở **Bản DE**.

## 7. Không nên tự làm

- Cài, xóa hoặc cập nhật plugin và giao diện; đổi đường dẫn đăng nhập; sửa tệp trên máy chủ. Đó là việc của người quản trị hệ thống, qua quy trình có kiểm thử và hoàn tác.
- Đưa mã nhúng của bên thứ ba (bản đồ, thống kê, video) vào nội dung: website chặn script ngoài, và việc này cần cập nhật chính sách bảo vệ dữ liệu.
- Chia sẻ tài khoản dùng chung. Mỗi người một tài khoản, bật xác thực hai lớp.

## 8. Khi có sự cố

Trang không mở, thư không tới, hồ sơ không nộp được, nghi bị truy cập trái phép: báo ngay người quản trị hệ thống; xem `SU-CO.md` cho phần kỹ thuật.

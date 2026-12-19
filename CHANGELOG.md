# Nhật ký phiên bản: BacklinkAZ SEO Tool (tool.backlinkaz.com)

Mỗi phiên bản là một commit có tag `vX.Y.Z` trên GitHub. Cách cài từng bản: xem mục "Nâng cấp lên …" trong README.md.

## v0.47.3 (19/12/2026)

**Cột Loại của bảng tài khoản gọn lại:**
- Chỉ còn một nhãn ngắn, **Chủ dự án** hoặc **Đối thủ**. Tool tự đánh giá: tên hoặc pháp nhân chứa thương hiệu dự án là chủ dự án, còn lại là đối thủ; tài khoản đã xác nhận trước đây vẫn được ưu tiên. Rê chuột vào nhãn để xem lý do.
- Bỏ các nút Chủ dự án, Đối thủ, Bỏ xác nhận và chữ "(đã xác nhận), dùng chung" khỏi cột này.
- Nút **Theo dõi** và **Loại** chuyển sang cột cuối (đổi tên từ "Link" thành **Thao tác**), cạnh link Xem.

## v0.47.2 (19/12/2026)

**Sửa lỗi:** Theo dõi tài khoản báo "0 mẫu, Đủ" trong khi trang Transparency Center hiện quảng cáo (ví dụ AR09023091947996184577 có 1 mẫu).

- Nguyên nhân: Google đôi khi trả danh sách mẫu rỗng ({}) ở lần tải đầu dù tài khoản có quảng cáo. Bộ thu thập coi một phản hồi rỗng, không có trang sau, là "đã liệt kê hết", nên ghi 0 mẫu và Đủ.
- Bộ thu thập 2.4.0: danh sách "Anywhere" rỗng thì nghỉ 5 giây, tải lại cả trang rồi xét lại. Tên miền được xét lại 1 lần, tài khoản theo dõi 2 lần. Tài khoản theo dõi vẫn rỗng sau 3 lần thì dừng và báo rõ lý do, không ghi lần quét 0 mẫu; có máy ở nhà thì việc chuyển sang máy đó như khi bị giới hạn. Nhật ký ghi các khóa bộ lọc của yêu cầu để chẩn đoán.
- Máy chủ: lần quét theo dõi không có mẫu nào không bao giờ được ghi "Đủ", và không tính mẫu biến mất.
- Tên miền thật sự không có quảng cáo vẫn quét xong như trước, chỉ chậm thêm một lần tải lại trang (khoảng 7 giây).

## v0.47.1 (19/12/2026)

**Cột Số ngày chạy** (tính từ ngày bắt đầu sớm nhất đến ngày hiển thị gần nhất, gồm cả hai ngày) thêm vào:
- trang dự án: bảng **10 tài khoản nhiều mẫu nhất** và bảng **Quốc gia chạy của từng tài khoản**;
- **Thời gian chạy của từng tài khoản**: ghi số ngày ở cuối mỗi vạch;
- dashboard: bảng **So sánh dự án** (số ngày dự án có quảng cáo) và bảng tài khoản ở **Xem theo một nước**.

Bảng Tài khoản nhà quảng cáo đã có cột này từ trước. Bấm tiêu đề cột để sắp xếp theo số ngày chạy.

## v0.47.0 (19/12/2026)

**Xóa dự án, loại đối thủ, bỏ theo dõi tài khoản.**

- **Quét dự án, xóa dự án:**
  - nút "Xóa dự án" ở trang dashboard của dự án, và nút "Xóa" ở từng dòng bảng So sánh dự án trên dashboard;
  - xóa dữ liệu của dự án ở mọi lần quét của mình (quản trị viên: mọi lần quét). Lần quét chỉ có dự án đó thì xóa cả lần quét; lần quét nhiều dự án thì chỉ bỏ phần của dự án đó và tính lại số tổng;
  - dự án được bỏ khỏi các nhóm dự án của mình. Có hộp xác nhận vì không hoàn tác được.
- **Quét dự án, loại đối thủ:**
  - nút "Loại" ở cột Loại của mọi bảng tài khoản: tài khoản đó không còn tính trong bảng, ô số liệu, biểu đồ, quốc gia và Excel của dự án;
  - tài khoản đã loại vẫn không hiện ở các lần quét sau;
  - mục "Đối thủ đã loại" (dashboard, trang dự án, trang lần quét) liệt kê các tài khoản đã loại, kèm nút **Khôi phục**;
  - quản trị viên loại thì áp dụng cho mọi người, giống nút Chủ dự án / Đối thủ.
- **Theo dõi tài khoản:** nút "Bỏ theo dõi" ở từng dòng của danh sách (trước chỉ có ở trang chi tiết), và chọn nhiều tài khoản để bỏ theo dõi cùng lúc. Bỏ theo dõi thì xóa các lần quét của tài khoản và dừng lần quét đang chờ.

## v0.46.0 (19/12/2026)

**"Quét nhiều đối thủ" đổi tên thành "Quét dự án"**, kèm cách gọi thống nhất trong toàn bộ phần Google ADS, cho đúng cách làm affiliate: mỗi tên miền quét là một **dự án**, còn **đối thủ** là các tài khoản quảng cáo khác đang chạy cho dự án đó.

- Cách gọi mới:
  - mục "Quét nhiều đối thủ" thành **Quét dự án**;
  - "sàn" thành **dự án**;
  - "Chính sàn" thành **Chủ dự án** (và "Có thể là chủ dự án");
  - "Bên thứ ba" thành **Đối thủ**;
  - "So sánh đối thủ" thành **So sánh dự án**, "Nhóm đối thủ" thành **Nhóm dự án**, "Tài khoản chạy cho nhiều sàn" thành **Đối thủ chạy cho nhiều dự án**.
  - File Excel và nút xác nhận loại tài khoản dùng cùng cách gọi. Link cũ có bộ lọc "Bên thứ ba" / "Chính sàn" vẫn chạy.
- **Bảng Quốc gia × dự án** có cột **Số đối thủ**: số tài khoản quảng cáo không phải chủ dự án có mẫu ở nước đó, không đếm trùng. Các nước được xếp theo số đối thủ. Cột số dự án có quảng cáo chỉ hiện khi so từ hai dự án.
- **Sửa lỗi:** ở bảng "Quốc gia chạy của từng tài khoản", tên tài khoản dài (ví dụ tên pháp nhân của Viettel) đè lên các cột bên cạnh. Tên giờ xuống dòng, tối đa 2 dòng; rê chuột để xem đủ tên.

## v0.45.2 (19/12/2026)

- Bảng **So sánh đối thủ** trên dashboard và trang lần quét: link Dashboard và Quét lại chuyển xuống dưới tên sàn, tiêu đề cột được xuống dòng. Bảng vừa màn hình hơn, nhãn "Chưa đủ" ở cột Đủ dữ liệu không còn bị link bên cạnh đè lên.

## v0.45.1 (19/12/2026)

**Trang một lần quét có dashboard tổng quan ở đầu trang**, để không phải bấm sang trang khác mới thấy.

- **Lần quét một website** (ví dụ chỉ deriv.com):
  - 6 ô số liệu: tài khoản (số còn chạy), bên thứ ba (%), mẫu quảng cáo (số còn chạy), quốc gia (nước nhiều nhất), tài khoản mới bắt đầu chạy trong 30 ngày, ngày bắt đầu chạy;
  - một dòng tình trạng: đủ dữ liệu hay chưa (thiếu nước nào), ngày quét, số lần Google báo 429, nút Quét lại khi chưa đủ;
  - ba biểu đồ nhỏ cạnh nhau: loại và trạng thái tài khoản, nước đăng ký, 10 nước nhiều mẫu nhất;
  - bảng 10 tài khoản nhiều mẫu nhất (kèm % số mẫu của website), bảng tô màu tài khoản × nước, thời gian chạy từng tài khoản;
  - bảng tài khoản và bảng quốc gia đầy đủ ở dưới; bảng tình trạng quét chi tiết thu gọn lại.
- **Lần quét nhiều website:** đầu trang là bảng so sánh, biểu đồ so sánh và bảng quốc gia × sàn của chính lần quét đó. Mỗi tên miền có link "Dashboard" mở dashboard của website trong lần quét này.
- Trang chi tiết website dùng chung dashboard mới.

## v0.45.0 (19/12/2026)

**Quét nhiều đối thủ thành công cụ so sánh các sàn**, kèm trang chi tiết từng website và nhóm đối thủ. Mọi số liệu lấy từ các lần quét đã có, không gửi thêm yêu cầu nào tới Google.

- **Dashboard Quét nhiều đối thủ** (`/ads`), xếp lại theo thứ tự đọc để quyết định có chạy ads hay không:
  - **Phạm vi so sánh:** chọn một nhóm đối thủ hoặc tất cả sàn đã quét. Khi các sàn được quét cách nhau từ 3 ngày trở lên thì có ghi chú.
  - **Ô tổng:** số sàn đang so, tài khoản quảng cáo (không đếm trùng), tài khoản còn chạy, quốc gia có quảng cáo, tài khoản chạy cho nhiều sàn. Một dòng nêu sàn nhiều và ít quảng cáo nhất.
  - **So sánh đối thủ:** mỗi sàn một dòng gồm ngày quét, số mẫu, mẫu còn chạy, tài khoản, tài khoản còn chạy, bên thứ ba (kèm %), số quốc gia, 3 nước nhiều mẫu nhất, ngày bắt đầu chạy, đủ dữ liệu chưa. Bấm tiêu đề cột để sắp xếp.
  - **Biểu đồ so sánh:** đổi chỉ số bằng nút (số mẫu, mẫu còn chạy, tài khoản, tài khoản còn chạy, bên thứ ba, quốc gia); cột tự xếp lại.
  - **Quốc gia × sàn:** bảng tô màu, mỗi ô là số mẫu của một sàn ở một nước. Có thêm "Số đối thủ có mặt" và "Tổng mẫu", xếp nước cạnh tranh nhất lên đầu. Hiện 30 nước, còn lại mở thêm.
  - **Xem theo một nước:** các sàn xếp theo số mẫu ở nước đó, và các tài khoản có mẫu ở đó.
  - **Tài khoản chạy cho nhiều sàn:** affiliate, IB hoặc agency có mẫu trỏ về từ hai sàn trở lên.
  - **Tất cả tài khoản:** bảng tài khoản, bộ lọc và Excel như trước. Bộ lọc giờ chỉ áp dụng cho bảng này, không đổi các phần so sánh ở trên.
  - Bỏ hai biểu đồ cũ (số tài khoản theo sàn, 15 nước gộp mọi sàn). Dòng thời gian các tài khoản chuyển sang trang chi tiết website.
- **Trang chi tiết website** (`/ads/site?d=tên-miền`), mở bằng cách bấm tên sàn ở mọi bảng:
  - ô tổng: tài khoản, còn chạy, bên thứ ba, số mẫu (còn chạy), số quốc gia, ngày bắt đầu chạy;
  - biểu đồ tài khoản theo loại và trạng thái, biểu đồ nước đăng ký tài khoản;
  - biểu đồ quốc gia chạy (20 nước nhiều mẫu nhất);
  - **Quốc gia chạy của từng tài khoản:** bảng tô màu 40 tài khoản nhiều mẫu nhất × 12 nước nhiều mẫu nhất;
  - **Thời gian chạy của từng tài khoản:** vạch từ ngày bắt đầu đến ngày hiển thị gần nhất, tối đa 150 tài khoản;
  - bảng Quốc gia chạy và bảng tài khoản (lọc, sắp xếp, tải Excel);
  - các lần quét của website, xem lại được từng lần.
- **Nhóm đối thủ** (`/ads/groups`):
  - tạo, sửa, xóa nhóm, tối đa 30 sàn mỗi nhóm và 50 nhóm mỗi người;
  - nút "Xem so sánh" mở dashboard chỉ với các sàn trong nhóm, và Tải Excel cũng theo nhóm;
  - "Quét lại cả nhóm" quét các sàn cùng lúc để so cùng thời điểm, và nhắc khi có sàn trong nhóm chưa quét;
  - nhóm là của từng người; quản trị viên thấy mọi nhóm.
- Cơ sở dữ liệu lên schema 45 (bảng `ads_groups`).

## v0.44.0 (19/12/2026)

**Lọc và sắp xếp kết quả quét Google Ads.**

- **Các lần quét** (`/ads/scans`):
  - bấm tiêu đề cột để sắp xếp theo ngày quét, tên miền, số tên miền, số tài khoản, số mẫu, số mẫu đã mở, tình trạng; quản trị viên xếp được theo người quét;
  - bộ lọc theo tên miền (gõ một phần, vd. "deriv"), tình trạng (Xong, Đang quét tiếp, Dừng giữa chừng), máy quét (máy chủ, máy ở nhà, extension cũ), từ ngày đến ngày (giờ Việt Nam), và người quét với quản trị viên;
  - dòng tổng: số tài khoản và số mẫu cộng lại của các lần quét đang lọc;
  - thêm cột Số tên miền; lần quét trên máy ở nhà ghi đúng "Quét trên máy ở nhà" (trước ghi nhầm là extension).
- **Trang một lần quét:**
  - bảng tài khoản có bộ lọc như dashboard (sàn, quốc gia đang chạy, nước đăng ký, loại, còn chạy, thời gian chạy tối thiểu), sắp xếp theo mọi cột và chia trang;
  - nút Tải Excel cạnh bảng tải đúng các tài khoản đang lọc;
  - bảng Tổng quan theo tên miền, Quốc gia chạy, Mẫu quảng cáo đã mở: bấm tiêu đề cột để sắp xếp ngay trên trang;
  - bảng Quốc gia chạy lọc ngay trên trang theo tên miền, tìm tên nước (gõ không dấu được, hoặc mã nước như VN) và chỉ hiện nước có quảng cáo.
- **Ô tìm tài khoản** (tên, pháp nhân hoặc mã AR) ở cả dashboard và trang một lần quét.
- **Sửa lỗi:** tài khoản có số ngày chạy không hợp lệ bị ẩn khỏi bảng dù không chọn "Thời gian chạy tối thiểu". Bộ lọc này giờ chỉ áp dụng khi được chọn.

## v0.43.0 (19/12/2026)

**Quét một sàn nhanh hơn mà số liệu vẫn chính xác.** Ba thay đổi:

- **Kết quả 2 bước:** liệt kê xong một tên miền là trang lần quét có ngay số mẫu, số tài khoản và số tài khoản còn chạy (đã chính xác). Trang ghi "Kết quả tạm" và tự cập nhật mỗi 20 giây. Phần quốc gia (và các tên miền còn lại) được điền dần vào cùng lần quét đó, không tạo lần quét mới.
- **Nhớ thông tin tài khoản:** tên pháp nhân và quốc gia đăng ký của tài khoản quảng cáo đã gặp trong 30 ngày được dùng lại. Quét lại một sàn thì không mở lại trang từng tài khoản, nên bớt được phần lớn yêu cầu gửi Google ở lần quét lại.
- **Chia nước cho máy chủ và máy ở nhà:** khi một máy nhận lần quét mà máy kia đang rảnh, máy nhận xét một nửa số nước, máy kia xét nửa còn lại cùng lúc. Hai nửa gộp vào một lần quét; tên miền chỉ ghi "đủ nước" khi cả hai nửa xong.
  - Nửa của máy kia bị lỗi hoặc bị giới hạn thì giao lại cho máy còn lại một lần.
  - Người dùng dừng lần quét thì nửa kia cũng dừng.
  - Lần quét chính bị Google giới hạn giữa chừng thì nửa kia vẫn chạy nốt cho các tên miền đã quét xong; các tên miền còn lại chuyển sang máy kia như trước.
  - Phần nước của máy kia không hiện thành dòng riêng trong bảng lần quét.
- Bảng Các lần quét có nhãn "Đang quét tiếp" cho lần quét đang có kết quả tạm.
- Bộ thu thập lên bản 2.3.0.

## v0.42.0 (19/12/2026)

**Máy chủ và máy ở nhà cùng quét từ một hàng đợi.** Máy ở nhà đang kết nối thì nhận lần quét tiếp theo, và hai máy chạy song song. Mỗi máy dùng một mạng riêng, nên mỗi máy gửi ít yêu cầu tới Google hơn.

- **Nhận việc:** máy ở nhà nhận cả lần quét tên miền lẫn lần quét theo dõi đang chờ. Nó ưu tiên lần quét đã được chuyển sang cho nó, rồi tới lần quét tên miền, cuối cùng là lần quét theo dõi. Máy chủ và máy ở nhà nhận việc bằng một câu lệnh duy nhất, ai nhận trước thì được, nên một lần quét không bao giờ chạy hai lần.
- **Chuyển việc cả hai chiều khi bị Google giới hạn:**
  - máy chủ bị giới hạn thì phần còn lại sang máy ở nhà, như trước;
  - máy ở nhà bị giới hạn thì phần còn lại sang máy chủ;
  - mỗi lần quét chỉ được chuyển một lần, để không chuyền qua lại mãi.
- **Máy ở nhà tắt giữa chừng:** sau 5 phút không báo gì, lần quét quay về hàng đợi chung để máy chủ nhận được. Riêng lần quét đã chuyển sang máy ở nhà vì máy chủ bị giới hạn thì vẫn chờ máy ở nhà.
- **Sửa lỗi:** hồ sơ Chrome của máy ở nhà được giữ giữa các lần quét, nên trang quét mới có thể gửi lại kết quả của lần quét trước hoặc quét tiếp việc cũ. Từ nay mỗi tab quét mới xóa trạng thái cũ của bộ thu thập. Dấu "đã gửi kết quả" cũng được ghi ngay, không chờ 3 giây.
- Dòng "Đang chờ, trước còn N lần quét" đếm cả hai máy.

## v0.41.1 (19/12/2026)

- Nút **Quét lại** cho từng tên miền: bấm là xếp một lần quét mới trên máy chủ, theo cách quét đủ mẫu, đủ nước từ v0.38.0. Nút có ở ba chỗ:
  - bảng lần quét ở trang Quét nhiều đối thủ, với các lần quét đã xong, đã dừng hoặc bị lỗi;
  - trang Các lần quét;
  - trang một lần quét, ở từng tên miền trong bảng Tổng quan theo tên miền.
- Lần quét theo cách cũ (mở vài mẫu mỗi tài khoản) ghi rõ "Cách quét cũ, nên quét lại".

## v0.41.0 (19/12/2026)

- **Thu gọn menu bên trái** để màn hình rộng hơn: nút ở góc trên của menu, cạnh chữ BacklinkAZ.
  - Khi thu gọn, menu chỉ còn cột biểu tượng rộng 68 px; đưa chuột vào biểu tượng thì hiện tên mục.
  - Bấm nút lần nữa để mở rộng lại.
- Tool nhớ lựa chọn bằng cookie `side` trong 1 năm, nên các trang sau không bị nhấp nháy.
- Chỉ áp dụng trên máy tính. Trên điện thoại, menu vẫn mở và đóng bằng nút ở thanh trên như cũ.
- Nút đọc được bằng trình đọc màn hình (`aria-expanded`, `aria-controls`); tên mục vẫn có trong trang khi menu thu gọn.

## v0.40.3 (19/12/2026)

- Bộ cài máy ở nhà 1.0.2 (`backlinkaz-agent-v1.0.2.zip`): dán khóa xong, `cai-dat.cmd` xóa dòng khóa khỏi màn hình và chỉ để lại 8 ký tự đầu, tránh lộ khóa khi chụp màn hình.

## v0.40.2 (19/12/2026)

- Bộ cài máy ở nhà 1.0.1 (`backlinkaz-agent-v1.0.1.zip`):
  - `cai-dat.cmd` không dùng Task Scheduler nữa, vì lệnh `schtasks /SC ONLOGON` cần quyền quản trị Windows nên báo "Access is denied".
  - Thay vào đó, bộ cài đặt file `BacklinkAZ-Agent.vbs` vào thư mục Startup của tài khoản Windows đang dùng, không cần quyền quản trị.
  - `go-cai-dat.cmd` xóa file này khi gỡ.

## v0.40.1 (19/12/2026)

- Danh mục **Google ADS** chuyển lên đầu, nằm trên Quản lý dự án (Dự án SEO), ở thanh bên trái và trang Tất cả công cụ.

## v0.40.0 (19/12/2026)

**Chức năng mới: Google ADS → Theo dõi tài khoản.** Theo dõi hằng ngày số lượng quảng cáo của từng tài khoản Google Ads (mã AR…).

- **Thêm tài khoản** theo một trong hai cách:
  - dán mã AR… hoặc link trang tài khoản trên Transparency Center, nhiều dòng một lúc;
  - bấm nút **Theo dõi** ở bảng tài khoản của Quét nhiều đối thủ (tài khoản đã theo dõi thì nút ghi "Đang theo dõi").
  Mỗi người theo dõi tối đa 50 tài khoản.
- **Lịch quét:** tài khoản vừa thêm được quét ngay, sau đó mỗi ngày một lần từ 1 giờ sáng giờ Việt Nam. Bấm **Quét ngay** để quét thêm bất cứ lúc nào.
- **Mỗi lần quét làm gì:**
  - liệt kê hết mẫu trên trang tài khoản tới trang cuối, kể cả tài khoản hàng chục nghìn mẫu;
  - xét 250 nước bằng bộ lọc vùng, ra số mẫu thật ở từng nước.
- **Trang một tài khoản có:**
  - tổng mẫu, số mẫu còn chạy 7 ngày và số nước, kèm chênh lệch so với lần trước;
  - biểu đồ tổng mẫu và mẫu còn chạy qua các lần quét;
  - **mẫu mới** so với lần trước, **mẫu ngừng chạy** (lần trước còn chạy, lần này 7 ngày không hiển thị), số mẫu biến mất khỏi Transparency Center;
  - quốc gia chạy kèm chênh lệch theo nước, lịch sử các lần quét, và cho biết lần quét đã đủ hay chưa.
- **Hàng đợi:** dùng chung với Quét nhiều đối thủ; lần quét tên miền luôn được chạy trước lần quét theo dõi. Máy chủ bị Google giới hạn thì lần quét theo dõi cũng chuyển sang máy ở nhà. Bảng lần quét ở trang Quét nhiều đối thủ chỉ hiện lần quét tên miền.
- **Quyền:** mỗi người chỉ thấy tài khoản mình theo dõi, quản trị viên thấy hết. Bỏ theo dõi thì xóa luôn các lần quét của tài khoản đó.
- **Bộ thu thập 2.2.0:** thêm chế độ tài khoản. Bộ nhớ trình duyệt được ghi tối đa 3 giây một lần, để chạy được tài khoản lớn.
- **Cơ sở dữ liệu:** schema 43, thêm bảng `ads_watch`, `ads_watch_scans`, `ads_watch_geo`, `ads_watch_cr` và cột `ads_jobs.kind`, `ads_jobs.watch_id`.

## v0.39.0 (19/12/2026)

**Máy ở nhà quét tiếp khi máy chủ bị Google giới hạn.**

- Mỗi lần quét vẫn chạy trên máy chủ trước. Có hai trường hợp chuyển sang máy ở nhà: Google báo 429 liên tục, hoặc trang Transparency Center không tải được trên máy chủ. Khi đó:
  - Các tên miền đã quét xong được lưu như trước.
  - Các tên miền còn lại thành một lần quét mới, gắn nhãn "Máy ở nhà", chờ máy ở nhà nhận.
  - Chưa có máy ở nhà nào thì giữ như cũ: báo "Google giới hạn".
- Trang mới **Google ADS → Quét nhiều đối thủ → Máy ở nhà**, chỉ quản trị viên mở được:
  - tạo khóa máy (chỉ hiện một lần; tool chỉ lưu bản băm);
  - thu hồi khóa;
  - xem lần cuối máy hỏi việc;
  - tải bộ cài `backlinkaz-agent-v1.0.0.zip`.
- Bộ cài cho Windows gồm `bz-agent.mjs` (Node.js 22 trở lên, không cần gói nào), `cai-dat.cmd`, `go-cai-dat.cmd`, `chay-an.vbs`, `HUONG-DAN.txt`.
  - Chương trình hỏi tool mỗi 30 giây.
  - Có việc thì mở Chrome hoặc Edge chạy ngầm bằng hồ sơ riêng, nạp đúng bộ thu thập mà máy chủ dùng, gửi tiến độ và kết quả lên tool.
  - `cai-dat.cmd` đặt chương trình tự chạy ngầm mỗi khi đăng nhập Windows.
- Ô "Quét trên máy chủ" ghi máy ở nhà đang kết nối hay không.
  - Lần quét trên máy ở nhà dừng được như lần quét trên máy chủ.
  - Máy ở nhà 5 phút không báo gì thì lần quét được xếp lại hàng một lần.
- API mới `/api/agent/...`, xác thực bằng khóa máy. Các `/api/...` khác vẫn trả 410.
- Logic theo dõi một lần quét (lưu kết quả, dừng, xin phần đã xong, không tiến triển, quá giờ) dùng chung cho máy chủ và máy ở nhà.
- Cơ sở dữ liệu: schema 42, thêm bảng `ads_agents` và các cột `ads_jobs.runner`, `agent_id`, `parent_id`, `rstate`.

## v0.38.1 (19/12/2026)

**Quét nhanh hơn nhiều, số liệu vẫn chính xác như v0.38.0.**

- Transparency Center là ứng dụng một trang. Sau lần tải đầu, bộ thu thập đổi nước và đổi trang tài khoản ngay trong trang đang mở, giống khi bấm ô chọn nước. Mỗi lần đổi chỉ cần một yêu cầu, khoảng 0,5 giây, thay vì tải lại cả trang mất vài giây.
- Đổi trong trang không được thì tự tải lại cả trang như cũ.
- Đã thử trên Chrome thật với deriv.com: đổi qua 8 nước mất 4,8 giây; đổi sang trang tài khoản khoảng 1 giây mỗi tài khoản. Kenya liệt kê được 289 mẫu.
- Thời gian ước tính: khoảng 3–4 phút một tên miền nhỏ, 5–8 phút với sàn nhiều quảng cáo (v0.38.0 ước 20–30 phút).
- Hai lần đổi trang cách nhau ít nhất 0,5 giây. Một lần quét tối đa 6 giờ.

## v0.38.0 (19/12/2026)

**Quét nhiều đối thủ lấy đủ mẫu và quốc gia chạy chính xác theo từng nước.** Trước đây deriv.com chỉ ra 160 mẫu, 45 tài khoản; thực tế Transparency Center có 1.113 mẫu, 115 tài khoản.

- **Sửa lỗi liệt kê thiếu mẫu.** Transparency Center chỉ tải thêm 40 mẫu khi trang được cuộn từ trên xuống chạm đáy. Bản trước cứ đặt trang ở đáy, nên dừng sau vài trang (160 mẫu). Bộ thu thập giờ kéo lên một đoạn rồi mới cuộn xuống đáy, và chỉ coi là đủ khi trang cuối không còn trang sau. Đã thử trên Chrome thật với deriv.com: đủ 1.113 mẫu.
- **Bỏ việc mở mẫu.** Ô "Số mẫu mở mỗi tài khoản" và cột "Bên trả tiền" không còn. Tổng số mẫu, số tài khoản, số mẫu của từng tài khoản, định dạng, ngày bắt đầu và ngày gần nhất, tài khoản còn chạy (7 ngày) đều lấy từ danh sách mẫu, nên chính xác khi danh sách đủ. Tên pháp nhân, nước đăng ký, tổng quảng cáo lấy từ trang của từng tài khoản.
- **Quốc gia chạy chính xác.** Với mỗi tên miền, tool liệt kê lại danh sách mẫu với bộ lọc vùng của Transparency Center cho từng nước (250 nước và vùng lãnh thổ), tới trang cuối. Kết quả là số mẫu thật hiển thị ở mỗi nước, cho tên miền và cho từng tài khoản. Trước đây chỉ biết quốc gia của vài mẫu đã mở.
- **Biết chắc số liệu đã đủ hay chưa.** Trang một lần quét có cột "Đủ chưa" và bảng **Quốc gia chạy**; Excel có cột "Đã liệt kê đủ mẫu và đủ nước". Google giới hạn giữa chừng hoặc trang không tải hết thì ghi "Chưa" kèm nước nào thiếu.
- **Excel:** trang "Mẫu quảng cáo đã mở" thay bằng trang **Quốc gia chạy** (tên miền, quốc gia, số mẫu, số tài khoản, số Google báo, đã liệt kê đủ). Thêm cột "Số quốc gia chạy". Lần quét cũ vẫn xuất được như trước.
- Thời gian: khoảng 20 đến 30 phút một tên miền (lâu hơn với sàn nhiều quảng cáo), vì phải xét từng nước. Mở trang cách nhau ít nhất 2 giây; gặp 429 thì nghỉ 30 giây rồi làm lại, không tính là lỗi. Một lần quét tối đa 12 giờ (trước là 6).
- Sửa: hết giờ hoặc không tiến triển thì tiến trình nền dừng bộ thu thập rồi lưu các tên miền đã quét xong (trước đây có thể không lưu).
- Cơ sở dữ liệu: schema 41, thêm bảng `ads_countries`, `ads_geo` và cột `ads_scans.geo_mode`, `ads_domains.list_end`, `ads_domains.geo_end`.

## v0.37.1 (19/12/2026)

**Gỡ hẳn extension Chrome quét quảng cáo.** Quét nhiều đối thủ chỉ còn chạy trên máy chủ (ô Quét trên máy chủ ở trang Google ADS → Quét nhiều đối thủ).

- Bỏ trang Cài extension, nút Extension ở đầu trang, tải extension (zip), tạo và thu hồi khóa. Đường dẫn cũ `/ads/extension…` đưa về trang Quét nhiều đối thủ kèm lời nhắn đã gỡ.
- Bỏ API nhận kết quả của extension: mọi đường dẫn `/api/...` trả 410 kèm lời nhắn, không đọc khóa, không lưu gì. Extension còn cài trên máy nào thì báo lỗi đó, không gửi được dữ liệu.
- Xóa bảng `api_keys` (schema 40). Mọi khóa extension đã tạo, kể cả khóa từng lộ, không dùng lại được.
- Bộ thu thập chuyển từ `extension/collector.js` sang `app/ads-collector.js` (không nằm trong thư mục web), cách quét giữ nguyên. Thư mục `extension/` đã xóa khỏi mã nguồn.
- Máy chủ chưa có Chrome: ô Quét chỉ báo cần cài Chrome (không còn gợi ý dùng extension).
- Lần quét cũ bằng extension vẫn xem, lọc, xuất Excel và xóa như trước; trang Các lần quét vẫn ghi "Quét bằng extension" cho các lần đó.

## v0.37.0 (19/12/2026)

**Quét nhiều đối thủ chạy trên máy chủ, không cần cài extension.** Gõ tên miền sàn ngay trên trang Google ADS → Quét nhiều đối thủ, bấm Quét; máy chủ tự quét bằng Chrome chạy ngầm và lưu kết quả như lần quét bằng extension (dashboard, Excel 4 trang). Không phải giữ cửa sổ nào mở, đóng trang cũng được.

- Tiến trình nền `bin/ads-worker.php`: cron mỗi phút bật khi có lần quét đang chờ; mỗi lúc một tiến trình, một lần quét, các lần khác xếp hàng. Dùng lại lớp Chrome của phần dựng trang (`app/Render.php`): Chrome không giao diện điều khiển qua đường ống, không mở cổng mạng, chạy dưới tài khoản không có quyền (`nobody`) khi cron là root, không tải ảnh; trước khi mở kiểm tra RAM trống (mặc định từ 600 MB, `ads_min_free_mb`).
- Cách lấy dữ liệu giữ nguyên như extension: nạp đúng `extension/collector.js` vào trang Transparency Center, chỉ nghe phản hồi trang tự tải về, không đọc token, không tự gửi RPC; khoảng 1 mẫu mỗi 7 đến 10 giây, nghỉ 30 giây khi Google báo 429, mở lại mẫu và liệt kê lại sau 429, Google giới hạn liên tục thì dừng. Chrome giữ nguyên dấu hiệu HeadlessChrome, không giả làm trình duyệt người dùng; nếu Google chặn địa chỉ IP của máy chủ thì báo, không tìm cách vượt.
- Trang Quét nhiều đối thủ có ô **Quét trên máy chủ** (tên miền, số mẫu mỗi tài khoản) và bảng các lần quét đang chờ / đang chạy / vừa xong trong 24 giờ: tiến độ theo tên miền và theo mẫu, thời gian ước tính, nút **Dừng** (lưu các tên miền đã quét xong), **Xem kết quả**. Trang tự tải lại 15 giây một lần khi có lần quét đang chạy (không tải lại khi đang gõ).
- Giới hạn: tối đa 30 tên miền mỗi lần, 5 lần quét chờ / chạy mỗi người, một lần quét tối đa 6 giờ, 15 phút không tiến triển thì dừng. Tiến trình bị ngắt (máy chủ khởi động lại) thì lần quét được chạy lại một lần.
- Quyền như các lần quét khác: mỗi người thấy và dừng được lần quét của mình; quản trị viên thấy và dừng được tất cả.
- Máy chủ chưa có Chrome: ô Quét báo lý do và tắt nút; extension Chrome vẫn dùng được (nút Extension ở đầu trang; gỡ ở v0.37.1).
- Trang Các lần quét ghi rõ "Quét trên máy chủ" hay "Quét bằng extension".
- Cơ sở dữ liệu: schema 39, thêm bảng `ads_jobs`.

## v0.36.2 (19/12/2026)

Sửa lỗi quét chậm và thiếu dữ liệu khi tab Transparency Center bị ẩn (gặp ở lần quét thật đầu tiên: deriv.com chỉ liệt kê được 40 trên 1.000–2.000 mẫu, 9 phút mới mở được 7 mẫu). Tab bị ẩn thì Chrome gần như dừng trang: hẹn giờ chỉ chạy khoảng 1 lần mỗi phút, trang không vẽ nên cuộn không tải thêm mẫu. Cần **tải lại extension bản 1.0.1**.

- **Extension 1.0.1:** bấm Quét thì Transparency Center mở trong **cửa sổ riêng** (tab đã mở sẵn thì được tách ra cửa sổ riêng). Cửa sổ bị ẩn, thu nhỏ hoặc bị che kín thì extension **tạm dừng**, báo trong popup ("Tạm dừng: cửa sổ Transparency Center đang bị ẩn…", nút "Mở cửa sổ quét"), hiện lại thì quét tiếp. Mẫu đang mở dở lúc bị ẩn được mở lại, không tính là một lần thử. Bấm Dừng khi đang tạm dừng thì dừng ngay.
- Liệt kê mẫu: cuộn thẳng tới cuối danh sách (trang tự tải thêm khoảng 40 mẫu mỗi lần), nghỉ 2,5 giây giữa hai lần; 10 lần liền không thêm mẫu thì coi là hết. Nhật ký ghi rõ khi lấy được ít hơn số Google báo.
- Tiến độ hiện theo từng mẫu ("tài khoản 1/16, mẫu 3/48, còn khoảng 7 phút cho sàn này").
- Hai tab Transparency Center không chạy chồng khi tab đang quét bị ẩn (khóa giữ chỗ 150 giây thay vì 20 giây).
- Popup báo khi tool có bản extension mới hơn (tool trả số bản extension sau mỗi lần gửi kết quả).
- Trang một lần quét: tên miền lấy được ít mẫu hơn số Google báo có nhãn **Thiếu mẫu** và lời nhắc quét lại.
- Trang Cài extension: hướng dẫn để cửa sổ quét hiện trên màn hình.

## v0.36.1 (19/12/2026)

- Menu có nhóm mới **Google ADS** (sau nhóm Tên miền). Công cụ quét quảng cáo của bản 0.36.0 chuyển vào nhóm này và đổi tên thành **Quét nhiều đối thủ**: menu bên trái, trang Tất cả công cụ, ô tìm kiếm, tiêu đề và đường dẫn vị trí của các trang `/ads`. Đường dẫn, dữ liệu và extension giữ nguyên, không cần cài lại extension.

## v0.36.0 (19/12/2026)

Công cụ mới **Quảng cáo đối thủ** (nhóm Tên miền, đường dẫn `/ads`): gõ tên miền sàn, liệt kê mọi tài khoản Google Ads đang chạy quảng cáo trỏ về tên miền đó, lấy từ Google Ads Transparency Center. Miễn phí.

- **Extension Chrome (Manifest V3)**, tải ở trang Cài extension (`/ads/extension`): ô nhập tên miền (tối đa 30 mỗi lần), số mẫu mở mỗi tài khoản (mặc định 3), nút Quét / Dừng / Tiếp tục / Gửi phần đã quét, thanh tiến độ và nhật ký. Phần quét chạy trong Chrome của người dùng, dùng lại cách của `atc-collector.js` v5: tải trang Transparency Center trong khung cùng tên miền, vá XMLHttpRequest của khung trước khi tải, chỉ đọc phản hồi trang tự tải về (SearchCreatives, GetAdvertiserById, GetCreativeById). Không tự gửi yêu cầu tới Google, không đọc token; máy chủ tool không gọi Transparency Center.
- **Tốc độ:** khoảng 1 mẫu mỗi 7 đến 10 giây, nghỉ 30 giây khi Google báo 429. Mới so với `atc-collector.js`: mẫu gặp 429 được mở lại sau khi nghỉ (tối đa 3 lần); gặp 429 lúc liệt kê mẫu của tên miền thì liệt kê lại (tối đa 3 lần) thay vì coi là "không có quảng cáo"; Google báo 429 liên tiếp 5 lần thì dừng, báo quét lại sau (dữ liệu đã quét giữ lại, bấm Tiếp tục). Tab tải lại giữa chừng thì quét tiếp; hai tab không quét cùng lúc.
- **Khóa extension:** mỗi người tạo khóa ở trang Cài extension (tối đa 10 khóa đang dùng), khóa chỉ hiện một lần, tool chỉ lưu bản băm SHA-256, thu hồi được. Khóa chỉ dùng để gửi kết quả quét.
- **API:** `POST /api/ads/scans` (Authorization: Bearer khóa) nhận các dòng T/G/O/A/D như `atc-collector.js`, thêm dòng B (số mẫu Google báo); `GET /api/ads/ping` kiểm tra khóa. Không dùng phiên đăng nhập, giới hạn 8 MB và 30 tên miền mỗi lần, dòng hỏng bị bỏ qua.
- **Excel đúng mẫu 4 trang** (Tổng quan, Tài khoản nhà quảng cáo, Mẫu quảng cáo đã mở, Ghi chú) như `tao-bao-cao.py`: cùng cột, cùng cách tính (còn chạy 7 ngày, thời gian chạy = gần nhất − bắt đầu + 1, quốc gia từ mẫu đã mở, mã vùng Google = 2000 + mã số ISO, tên nước tiếng Việt), tiêu đề nền xanh, ngày dạng yyyy-mm-dd, link "Mở", cố định dòng đầu, bộ lọc. Tải cho từng lần quét, hoặc theo bộ lọc đang xem trên dashboard.
- **Dashboard:** lọc theo sàn, quốc gia chạy, nước đăng ký, loại (chính sàn / bên thứ ba), còn chạy hay đã ngừng, thời gian chạy tối thiểu; 4 ô số và câu tóm tắt; biểu đồ so sánh sàn (còn chạy / đã ngừng), 15 quốc gia nhiều nhất, dòng thời gian 40 tài khoản nhiều mẫu nhất; bảng tài khoản sắp xếp theo cột, 100 dòng mỗi trang. Mỗi sàn lấy lần quét mới nhất. Biểu đồ vẽ bằng HTML/CSS, không thư viện ngoài.
- **Xác nhận loại tài khoản ngay trên web:** nút Chính sàn / Bên thứ ba / Bỏ xác nhận ở mỗi dòng, được ưu tiên hơn cách đoán theo tên. Người thường ghi vào danh sách của mình; quản trị viên ghi vào danh sách dùng chung cho mọi người. Có sẵn dòng của `chinh-san.csv` (foreximf.com) trong danh sách dùng chung.
- **Quyền:** mỗi người chỉ xem lần quét của mình; quản trị viên xem mọi lần quét (lọc theo người quét) và xóa được tất cả; người quét xóa được lần quét của mình.
- Bộ ghi Excel có thêm `Xlsx::buildRich()` (màu tiêu đề, ngày, link, cố định dòng, bộ lọc).
- Cơ sở dữ liệu: schema 38, thêm 7 bảng (`ads_scans`, `ads_domains`, `ads_accounts`, `ads_advertisers`, `ads_creatives`, `ads_own`, `api_keys`), không sửa bảng cũ.

## v0.35.2 (18/12/2026)

- **Phân tích tên miền: xóa lô ngay ở danh sách.** Tick nhiều lô rồi bấm "Xóa lô đã chọn", hoặc bấm "Xóa" trên từng dòng (có hỏi xác nhận). Chỉ xóa lô của chính tài khoản; kết quả từng tên miền vẫn giữ để dùng lại, credit đã dùng không được trả lại.
- **Dự án SEO: màu cho tab.** Tab lớn (Tổng quan, Giai đoạn, Việc, Content, Từ khóa, Đối thủ, Backlink, Chi phí, AI, Thông tin) mỗi tab một màu riêng: chấm màu, số đếm cùng màu, tab đang mở tô nền màu đó. Tab nhỏ trong trang (Chưa xong, Quá hạn…, Tất cả, Top 3…) có viền trái theo màu tab lớn, tab đang chọn tô nhạt cùng màu và gạch chân. Ở tab Việc: số Quá hạn màu đỏ, Hạn trong 7 ngày màu vàng, Đang làm màu xanh dương, Đã xong màu xanh lá.

## v0.35.1 (18/12/2026)

- **Sửa:** trang Cài đặt hiện hàng loạt dòng `Warning: is_readable(): open_basedir restriction in effect… app/Spell.php on line 44` trên máy chủ bật open_basedir (aaPanel). Công cụ không còn thử đọc thư mục từ điển nằm ngoài open_basedir.
- Từ điển chính tả đọc thêm ở thư mục riêng `storage/dict` của công cụ. Khi open_basedir chặn `/usr/share/hunspell`, khung Kiểm tra chính tả ở Cài đặt hiện lệnh chép từ điển vào đó.

## v0.35.0 (18/12/2026)

**Trợ lý AI cho Dự án SEO** (Claude, Messages API của Anthropic). Chỉ chạy khi bấm, có trần token mỗi tháng.

- **Cài đặt AI** (`/settings/ai`, quản trị viên): API key của Claude (mã hóa khi lưu, không hiển thị lại), mô hình (Claude Sonnet 5.5 mặc định, Haiku 5.5, Opus 5.5), **trần token mỗi tháng** (mặc định 2.000.000, tính cả token gửi đi và trả về), số token đã dùng trong tháng, nút **Thử kết nối**. Trang Cài đặt chung có khung Trợ lý AI.
- **Dự án → tab AI (mới):**
  - **Việc nên làm tiếp:** Claude đọc số liệu của dự án và đề xuất tối đa 8 việc kèm lý do dựa trên số liệu, nhóm việc và mức ưu tiên; tích chọn rồi **thêm thẳng vào Việc cần làm** (hạn 7 ngày sau, gắn giai đoạn đang chạy, ghi chú "Gợi ý của AI").
  - **Nhận xét kết quả giai đoạn:** khoảng 150–250 chữ để gửi khách (kết quả so với mục tiêu, điểm tốt, điểm chưa đạt, việc giai đoạn sau). Nút **Đưa vào báo cáo khách**: nhận xét hiện trong báo cáo `/pr/…` của giai đoạn đó (mỗi giai đoạn một nhận xét). Tab Giai đoạn hiện nhận xét gần nhất của từng giai đoạn.
  - **Dàn ý bài** cho bài ở trạng thái Ý tưởng, Dàn ý, Đang viết, Cần tối ưu lại: title, meta description, H1, các H2/H3, ý chính, câu hỏi thường gặp, gợi ý link nội bộ; có xem các bài cùng chủ đề của đối thủ. Nút **Chép dàn ý vào ghi chú của bài** (bài Ý tưởng chuyển sang Dàn ý). Tab Content có link "Dàn ý AI" ở từng bài.
- **Dữ liệu gửi cho Claude:** chỉ số Search Console đã tổng hợp, từ khóa và vị trí, tiêu đề và trạng thái content, tên việc, số backlink, khoảng trống so với đối thủ. Không gửi API key, mật khẩu hay ghi chú của mục Tài sản. Lời dặn hệ thống yêu cầu chỉ dựa trên số liệu được đưa, không bịa số.
- Tới trần token thì Trợ lý AI dừng tới tháng sau và báo rõ.
- Thanh tab của dự án thêm "AI".
- Cơ sở dữ liệu: APP_SCHEMA 37, bảng `pj_ai`.
- **Đã kiểm tra** với Messages API giả lập (khóa sai, thử kết nối, gợi ý việc dạng JSON, nhận xét, dàn ý, trần token, báo cáo khách). **Chưa kiểm tra được:** gọi Claude API thật.

## v0.34.0 (18/12/2026)

**Thứ hạng thật trên Google qua Serper** cho từ khóa quan trọng của Dự án SEO (tùy chọn, mặc định tắt, có trần credit).

- **Từ khóa ★ (quan trọng):** tab Từ khóa có nút "★ Quan trọng" / "Bỏ ★" cho các từ khóa đã chọn và bộ lọc "★ Quan trọng". Chỉ từ khóa ★ được check thứ hạng thật.
- **Khung "Thứ hạng thật trên Google (Serper)"** ở tab Từ khóa: bật tự check mỗi tuần, độ sâu Top 10 (1 credit mỗi từ khóa) hoặc Top 20 (hỏi thêm trang 2, thêm 1 credit, khi không thấy website ở trang 1), **trần credit mỗi tháng của dự án** (mặc định 400), số credit đã dùng trong tháng, ước tính credit mỗi tháng, nút "Check ngay các từ khóa ★" (bỏ qua từ khóa vừa check trong 1 giờ).
- Dùng chung API key ở Cài đặt Serper (Check link & index), theo quốc gia / ngôn ngữ đã đặt ở đó; key hết credit thì tự chuyển key kế tiếp như Check link & index. Chỉ tài khoản được dùng Serper mới thấy phần này.
- **Bảng từ khóa có cột "Google":** vị trí thật lần check gần nhất (#3, hoặc >10 / >20 khi không có trong độ sâu đã check), thay đổi so với lần trước, ngày check.
- **Trang một từ khóa:** top 10 Google lần check gần nhất (tên miền, tiêu đề, link; dòng của website được tô), lịch sử các lần check.
- **Tab Đối thủ, khung "Ai đang ở top 10 các từ khóa ★":** tên miền có mặt ở top 10 nhiều từ khóa ★ nhất, vị trí trung bình, các từ khóa; nút "+ Theo dõi" để thêm thành đối thủ. Bỏ website của dự án và các nền tảng lớn (Facebook, YouTube, TikTok, Wikipedia, Shopee…).
- Cron check từ khóa ★ quá 7 ngày, tối đa 15 giây mỗi phút, dừng khi tới trần credit của tháng.
- Cơ sở dữ liệu: APP_SCHEMA 36, bảng `pj_serp`; cột `pj_keywords.important`, `serp_pos`, `serp_prev`, `serp_url`, `serp_at`, `serp_top`; `pj_projects.serp_on`, `serp_depth`, `serp_cap`.
- Ghi chú về giá: theo các trang so sánh giá bên ngoài (Serper không công bố trên trang công khai), một lượt tìm tới 10 kết quả tốn 1 credit; tool luôn hỏi 10 kết quả mỗi trang.
- **Đã kiểm tra** với Serper giả lập (độ sâu 10 / 20, trần credit, top 10). **Chưa kiểm tra được:** gọi Serper thật cho thứ hạng.

## v0.33.0 (18/12/2026)

**Cảnh báo Dự án SEO qua Telegram, bằng một bot riêng của công cụ.**

- **Cài đặt Telegram** (`/settings/telegram`, quản trị viên): hướng dẫn tạo bot với @BotFather, dán khóa bot (mã hóa khi lưu, không hiển thị lại, kiểm tra đúng dạng), nút **Tìm chat id** (đọc tin nhắn gần đây của bot: người đã bấm Start, nhóm có bot) rồi chọn nơi nhận, giờ gửi mỗi ngày (mặc định 07:30 giờ Việt Nam), nút **Gửi tin thử**. Trang Cài đặt chung có khung Telegram.
- **Bản tóm tắt mỗi sáng** cho từng dự án đang chạy, chỉ gửi khi có việc cần chú ý:
  - việc quá hạn (số ngày quá hạn) và việc hạn hôm nay;
  - từ khóa rơi khỏi top 10, tụt từ 5 bậc, mới vào top 10 (vị trí 7 ngày so với 7 ngày trước);
  - bài đã đăng mà Google chưa index (theo lần hỏi Google gần nhất);
  - backlink chết, chuyển hướng hoặc không còn link về website (theo lần Check link & index gần nhất);
  - lượt nhấp 7 ngày giảm từ 30% so với 7 ngày trước (khi trước đó có từ 20 lượt);
  - bài mới của đối thủ.
  - Bài chưa index, backlink hỏng và bài mới của đối thủ chỉ báo một lần; hết rồi bị lại thì báo lại.
- **Tab Thông tin của dự án, khung Cảnh báo Telegram:** bật / tắt, chọn loại cảnh báo, chat id riêng cho dự án (để trống thì dùng chat mặc định), **Xem trước** nội dung (không gửi), **Gửi ngay**.
- Cron gửi mỗi ngày một lần sau giờ đã đặt; lỗi gửi hiện ở trang Cài đặt Telegram. Không dùng webhook, không mở thêm cổng trên VPS.
- Trang Cài đặt chung: khung SE Ranking ghi số tài khoản còn dùng được.
- Cơ sở dữ liệu: APP_SCHEMA 35, cột `pj_projects.tg_on`, `tg_chat`, `tg_types`.
- **Đã kiểm tra** với Bot API giả lập (lưu khóa, tìm chat id, gửi thử, chat sai, cron một lần mỗi ngày). **Chưa kiểm tra được:** gửi qua Telegram thật.

## v0.32.0 (18/12/2026)

**Nhiều tài khoản SE Ranking (tự đổi khi hết credit)** và **Đối thủ** trong Dự án SEO.

- **Cài đặt SE Ranking: nhiều tài khoản.**
  - Thêm bao nhiêu tài khoản (API key Data API) cũng được, mỗi tài khoản có tên gợi nhớ. Bảng tài khoản: tình trạng (Đang dùng, Dự phòng, Hết credit, Khóa sai, Chưa có quyền Data API), số credit còn, số credit công cụ đã dùng bằng tài khoản đó.
  - Công cụ dùng tài khoản đầu tiên còn dùng được. **Hết credit, sai khóa hay không có quyền thì tự chuyển sang tài khoản kế tiếp và chạy tiếp ngay** trong cùng lượt; chỉ khi không còn tài khoản nào thì các lô mới dừng.
  - Mỗi ngày công cụ hỏi lại số dư (0 credit) của tài khoản đã hết credit; có credit trở lại (gói tháng mới) thì tự dùng lại.
  - Nút Kiểm tra, Dùng lại, Lên trên (đổi thứ tự ưu tiên), Xóa. Khóa trùng bị từ chối. Số credit còn hiện ở trang tạo lô là tổng của các tài khoản còn dùng được.
  - Khóa đơn của bản trước tự thành "Tài khoản 1", giữ nguyên tình trạng và số dư đã lưu.
- **Dự án SEO, tab Đối thủ (mới):** tối đa 10 đối thủ mỗi dự án.
  - **Bài mới và bài đã gỡ (miễn phí):** mỗi tuần đọc sitemap của từng đối thủ (robots.txt, /sitemap.xml, /sitemap_index.xml, /wp-sitemap.xml, có thử www), tối đa 5.000 URL; bỏ trang chuyên mục, thẻ, tác giả, phân trang. Lần đọc đầu chỉ ghi nhận các trang đang có; từ lần sau, trang mới và trang bị gỡ hiện trong danh sách. Cron mở trang mới để lấy tiêu đề (mỗi trang cách 1 giây), sau đó mở dần tối đa 400 trang cũ mỗi đối thủ. Nút "Đọc lại" sitemap ngay.
  - **Khoảng trống nội dung (miễn phí):** chủ đề đối thủ đã viết mà website chưa có, so từ có nghĩa (bỏ dấu, bỏ từ nối và từ quảng cáo như "uy tín", "giá rẻ") của tiêu đề hoặc đường dẫn với tiêu đề và đường dẫn các trang của website, danh sách content và từ khóa của dự án. Chủ đề nhiều đối thủ cùng viết đứng trước. Tích chọn để đưa vào tab Content ở trạng thái Ý tưởng (ghi chú kèm link bài của đối thủ).
  - **Số liệu SE Ranking hằng tháng:** đầu mỗi tháng cron tạo một lô Phân tích tên miền cho website của dự án và các đối thủ (ref domain, backlink, điểm uy tín, traffic, số từ khóa; dùng lại kết quả trong 30 ngày), có kiểm tra mức credit tối đa một lô và số dư. Xong lô thì số liệu được lưu theo tháng: bảng so với tháng trước và bảng 6 tháng gần nhất. Nút "Lấy số liệu ngay".
- Thanh tab của dự án gọn lại (Giai đoạn, Việc, Content, Từ khóa, Đối thủ, Backlink, Chi phí, Thông tin) để vừa một dòng.
- Cơ sở dữ liệu: APP_SCHEMA 34, thêm bảng `pj_comps`, `pj_comp_pages`, `pj_comp_snaps`; cột `pj_projects.comp_month`, `pj_projects.comp_batch`. Cài đặt SE Ranking chuyển từ `set:sr_key` sang `set:sr_keys` (tự chuyển).
- **Đã kiểm tra** trên MariaDB 10.11 với SE Ranking giả lập (3 tài khoản: hết credit, còn credit, sai khóa; tự chuyển trong cùng lượt) và 2 website đối thủ giả lập. **Chưa kiểm tra được:** gọi API thật của SE Ranking với nhiều tài khoản.

## v0.31.0 (18/12/2026)

**Dự án SEO, giai đoạn 2:** giai đoạn & KPI, chi phí, backlink & tài sản, kho site đặt link, báo cáo gửi khách. Không nối CRM. Mọi số liệu lấy từ Search Console đã kết nối và từ phần bạn nhập, không tốn phí.

- **Giai đoạn & KPI** (tab mới): mỗi giai đoạn có tên, ngày bắt đầu / kết thúc, ngân sách, ghi chú và mục tiêu bằng số (lượt nhấp / 28 ngày, từ khóa top 10, trang đã index, bài đăng trong kỳ, backlink trong kỳ). Bảng kết quả tự tính:
  - lượt nhấp, lượt hiển thị, vị trí trung bình: đầu kỳ là 28 ngày trước ngày bắt đầu, hiện tại / cuối kỳ là 28 ngày tới ngày kết thúc (hoặc tới ngày có số liệu gần nhất);
  - từ khóa top 10, top 3: vị trí bình quân 7 ngày trước ngày bắt đầu và 7 ngày cuối;
  - trang đã index: theo lần quét gần nhất trước mỗi mốc (lịch sử quét của Website & audit);
  - bài đăng, backlink đặt, việc của giai đoạn đã xong, chi phí trong kỳ so với ngân sách.
  - Mức đạt có thanh tiến độ; với chỉ số tăng, mức đạt tính trên phần tăng thêm so với đầu kỳ. Giai đoạn sắp tới chỉ hiện mục tiêu. Nút tạo nhanh 3 giai đoạn theo tháng.
  - Việc cần làm gắn được vào giai đoạn (mặc định giai đoạn đang chạy); mỗi giai đoạn liệt kê việc của nó.
  - Trang Tổng quan dự án có khung giai đoạn đang chạy.
- **Chi phí** (tab mới): nhập khoản chi theo ngày và hạng mục (Backlink / guest post, Báo PR, Textlink báo, Entity / social, Viết content, Công cụ / API, Nhân công, Khác); nhận số tiền dạng `1.500.000`, `1,5tr`, `800k`. Giá của từng backlink tự cộng vào. Chỉ số: tổng chi, chi tháng này, phí khách trả và phần còn lại (nhập phí ở Thông tin dự án), chi cho mỗi từ khóa top 10, chi cho mỗi lượt nhấp tăng thêm so với 28 ngày trước khi dự án bắt đầu; chi theo hạng mục; chi theo giai đoạn so với ngân sách.
- **Backlink & tài sản** (tab mới):
  - Dán backlink đã đặt: `link | anchor | trang đích | giá` (nhận cột tab từ Google Sheets), loại link, ngày đặt. Link trùng trong dự án bị bỏ.
  - Báo tên miền nguồn có từ 2 link trở lên cho cùng dự án.
  - Tích chọn link → **Tạo lô Check link & index** (chưa có API key Serper thì chỉ check tình trạng link); kết quả index gần nhất và việc có link về website hiện ngay trong bảng.
  - Tài sản của dự án: tài khoản social / entity, tên miền, hosting, công cụ, tài liệu (không lưu mật khẩu).
- **Kho site đặt link** (`/projects/vendors`, dùng chung mọi dự án): tên miền, loại, giá, chỉ số, liên hệ, ghi chú; dán nhiều dòng `tên miền | giá | chỉ số | liên hệ` (tên đã có thì cập nhật); mỗi tên ghi đã đặt link cho dự án nào, bao nhiêu link. Backlink thêm vào dự án mà không ghi giá thì lấy giá ở kho.
- **Báo cáo gửi khách** (`/pr/…`, bật ở Thông tin dự án): link chỉ xem, chọn giai đoạn, bảng kết quả so với mục tiêu (không có chi phí), biểu đồ lượt nhấp, từ khóa chính, việc đã làm, bài đã đăng, backlink đã đặt trong kỳ; in hoặc lưu PDF. Tạo link mới để thu hồi link cũ, hoặc tắt link.
- Thông tin dự án: thêm ô phí dự án khách trả. Xóa dự án xóa cả giai đoạn, chi phí, backlink, tài sản (không xóa kho site đặt link).
- Biểu đồ của dự án ghi đúng tên vạch dọc ("Ngày đăng bài", "Ngày bắt đầu giai đoạn") thay cho "Ngày sửa bài".
- Cơ sở dữ liệu: APP_SCHEMA 33, thêm bảng `pj_phases`, `pj_costs`, `pj_links`, `pj_assets`, `pj_vendors`; cột `pj_tasks.phase_id`, `pj_projects.fee`, `pj_projects.report_token`.
- **Đã kiểm tra:** nâng cấp từ v0.30.1 trên MariaDB 10.11 và cài mới trên SQLite; mọi trang, form, báo cáo khách, tạo lô Check link từ dự án, với Search Console giả lập.

## v0.30.1 (18/12/2026)

**Nối Search Console cho từng website bằng email riêng của website đó.**

- Trang Search Console, bước 3 (đổi tên thành "Nối Search Console cho từng website"): website chưa có tài khoản Google nào xem được có nút **"Đăng nhập email quản lý website này"**; website đã nối có thêm link **"Dùng email khác"** và hiện email đang dùng.
- Bấm nút thì mở **cửa sổ đăng nhập Google nhỏ**, luôn hiện bảng chọn tài khoản (các tài khoản đang đăng nhập trong Chrome, hoặc "Dùng tài khoản khác"). Lần sau email đã dùng cho website được gợi ý sẵn.
- Đăng nhập xong, tool **tự chọn property của đúng website đó** (property tên miền trước, rồi property URL), bắt đầu lấy số liệu Search Console, cho các dự án của website lấy lại thứ hạng ở lượt cron tới; cửa sổ tự đóng và trang đang mở tải lại, hiện kết quả.
- Email chọn không có quyền xem website: báo rõ email nào và website nào; email đó vừa thêm mới mà không xem được website nào thì tool không lưu lại.
- Trình duyệt chặn cửa sổ nhỏ thì nút chuyển cả trang sang Google rồi quay về đúng trang cũ.
- Trang Tổng quan và tab Từ khóa của dự án: website chưa nối Search Console có sẵn nút đăng nhập email cho website đó.
- Nút "Kết nối tài khoản Google" ở bước 2 và cách chọn property ở bước 3 vẫn như cũ.
- Cơ sở dữ liệu: APP_SCHEMA 32, thêm cột `sites.gsc_email`.

## v0.30.0 (18/12/2026)

Công cụ mới **Dự án SEO** (nhóm menu mới "Quản lý dự án", đường dẫn `/projects`): mỗi dự án gắn một website đã có trong tool và gom việc cần làm, danh sách content, từ khóa theo dõi và chỉ số của website vào một chỗ. Giai đoạn 1, chỉ dùng nguồn miễn phí (Search Console mà tool đã kết nối).

- **Danh sách dự án:** số dự án đang chạy, việc quá hạn, việc hạn hôm nay, số từ khóa theo dõi; khung "Việc cần làm hôm nay" gom việc quá hạn, hạn hôm nay, ngày mai và đang làm của mọi dự án, tick xong ngay tại đó; bảng dự án có lượt nhấp 28 ngày, vị trí trung bình (so với 28 ngày trước), số từ khóa top 10, việc còn lại, content đang làm.
- **Tạo dự án:** chọn website có sẵn hoặc gõ tên miền mới (tool thêm website và bắt đầu quét như nút Thêm website), khách hàng, ngày bắt đầu / kết thúc, mục tiêu, tạo sẵn việc theo mẫu.
- **Tổng quan dự án:** lượt nhấp, lượt hiển thị, CTR, vị trí trung bình 28 ngày so với 28 ngày trước; số từ khóa top 10 so với 7 ngày trước; việc còn lại; điểm audit. Biểu đồ lượt nhấp và hiển thị 28 ngày, 90 ngày hoặc 16 tháng (theo tuần), có vạch ngày đăng bài. Việc sắp tới, thông tin dự án, phân bố từ khóa theo vị trí, từ khóa lên / xuống hạng nhiều nhất trong 7 ngày, số bài theo từng trạng thái và bài đang giảm lượt nhấp.
- **Việc cần làm:** nhóm (Kỹ thuật, Onpage, Content, Backlink & entity, Báo cáo, Khác), ưu tiên, hạn, ghi chú, trạng thái Cần làm / Đang làm / Đã xong; lọc theo quá hạn, hạn trong 7 ngày, đang làm, đã xong và theo nhóm. **Việc lặp lại** hằng ngày, hằng tuần, hằng tháng: khi đánh dấu xong, tool tự tạo lần kế tiếp (hằng tháng rơi vào ngày không có, ví dụ 31, thì lấy ngày cuối tháng). **4 bộ việc mẫu:** Khởi động dự án (8 việc), Tối ưu onpage (6), Entity & backlink (3), Việc định kỳ (4).
- **Content:** tiêu đề, từ khóa chính, URL, người viết, hạn, ngày đăng, ghi chú; trạng thái Ý tưởng → Dàn ý → Đang viết → Chờ duyệt → Đã đăng → Cần tối ưu lại, đổi ngay trên bảng. Bài có URL hiện lượt nhấp 28 ngày (so với 28 ngày trước), vị trí, lượt hiển thị từ Search Console và tình trạng index từ mục Website & audit. Mục **Cần chú ý**: bài Cần tối ưu lại và bài đã đăng giảm lượt nhấp từ 30% (khi 28 ngày trước có từ 10 lượt nhấp). Dán nhiều bài một lần (`tiêu đề | từ khóa | URL`, nhận cả cột cách nhau bằng tab từ Google Sheets).
- **Từ khóa theo dõi (miễn phí, từ Search Console):** tối đa 500 từ khóa mỗi dự án, có nhóm và URL mục tiêu. Mỗi ngày tool hỏi Search Console vị trí trung bình theo ngày của đúng câu truy vấn đó (bộ lọc regex, gom nhiều từ khóa vào một lần hỏi); từ khóa mới lấy lịch sử 180 ngày, sau đó lấy lại 12 ngày gần nhất. Bảng: vị trí 7 ngày, thay đổi so với 7 ngày trước đó, vị trí tốt nhất 90 ngày, lượt nhấp / hiển thị 28 ngày, đường xu hướng 13 tuần, trang Google đang chọn (báo khi khác URL mục tiêu, hoặc khi từ 2 trang trở lên cùng nhận từ 20% lượt hiển thị). Lọc Top 3, 4–10, 11–30, sau 30, chưa có hiển thị, lên / xuống hạng; lọc theo nhóm; sắp xếp theo cột; đổi nhóm, bỏ theo dõi nhiều từ khóa; nút "Cập nhật thứ hạng ngay".
- **Trang một từ khóa:** biểu đồ vị trí theo ngày 28 / 90 / 180 ngày (vị trí 1 ở trên, vạch vị trí 10), các trang Google cho lên với từ khóa trong 28 ngày, sửa nhóm và URL mục tiêu.
- **Gợi ý từ khóa từ Search Console:** câu truy vấn website đã có hiển thị trong 28 ngày mà chưa theo dõi, theo nhiều hiển thị, nhiều lượt nhấp hoặc gần top 10 (vị trí 8–20); tích để thêm.
- Từ khóa so khớp có phân biệt dấu: "hút bể phốt vinh" và "hut be phot vinh" là hai từ khóa riêng (cột `kw_key` dùng collation `utf8mb4_bin` trên MySQL / MariaDB).
- Thứ hạng do cron lấy, mỗi dự án mỗi ngày một lần (lỗi thì thử lại sau 3 giờ), tối đa 15 giây mỗi phút. Dự án Đã kết thúc không còn tự lấy. Đổi website của dự án thì lịch sử thứ hạng cũ bị xóa và lấy lại.
- Nút Tạo mới có "Dự án SEO"; trang Tổng quan có thẻ Dự án SEO; ô tìm kiếm tìm được dự án theo tên và khách hàng.
- Chỉ người tạo xem được dự án của mình. Xóa dự án không xóa website và số liệu audit, Search Console của website.
- Cơ sở dữ liệu: APP_SCHEMA 31, thêm bảng `pj_projects`, `pj_tasks`, `pj_content`, `pj_keywords`, `pj_rank`. Không sửa bảng cũ.
- **Đã kiểm tra:** nâng cấp cơ sở dữ liệu từ v0.29.2 lên v0.30.0 trên MariaDB 10.11 (và SQLite); mọi trang, form, cron và trường hợp Google từ chối quyền (403) với máy chủ Search Console giả lập. **Chưa kiểm tra được:** gọi Search Console thật (bộ lọc regex `includingRegex` theo tài liệu của Google).

## v0.29.2 (17/12/2026)

- **Check link & index: sắp xếp theo cột trong từng lô.** Tiêu đề các cột #, Link, Mã trạng thái, Index, Link về site và Đã check là nút sắp xếp có biểu tượng hai mũi tên, giống Phân tích tên miền. Bấm lần nữa để đổi chiều; bấm # để về thứ tự nhập. Cột Check tay và Xóa không xếp.
- Thứ tự của từng cột khi bấm lần đầu:
  - **Link:** A đến Z theo chữ của link, không tính `http://` và `https://`.
  - **Mã trạng thái:** lỗi trước: không kết nối được, 5xx, 4xx, 3xx rồi 2xx.
  - **Index:** đã index, chưa index, không cho index, chuyển hướng, link chết, không check index, lỗi kiểm tra, đang chờ.
  - **Link về site:** có link trước (dofollow rồi nofollow), sau đó không thấy.
  - **Đã check:** mới nhất trước.
- Link chưa có số liệu ở cột đang xếp (ví dụ chưa check) luôn nằm cuối, dù xếp chiều nào. Hai link bằng nhau giữ thứ tự nhập.
- **Cách xếp đi cùng bộ lọc:** lọc theo nhóm mã hoặc theo kết quả, chuyển trang, check lại, đánh dấu kết quả hay xóa link đều giữ nguyên cột và chiều đang xếp. Trước đây sau khi sửa tay một kết quả, các nút lọc theo kết quả còn làm mất bộ lọc nhóm mã; nay giữ cả hai.
- **Tệp xuất Excel và CSV theo đúng cột và chiều đang xem** (vẫn gồm mọi link của lô). Trang báo cáo gửi khách giữ thứ tự nhập.
- Nút sắp xếp dùng chung một đoạn mã cho Phân tích tên miền và Check link & index.
- Không đổi cơ sở dữ liệu (APP_SCHEMA vẫn 30), không tốn credit Serper.

## v0.29.1 (17/12/2026)

Xóa lô trong Check link & index: xóa nhiều lô một lần và nút xóa rõ ràng ở từng lô.

- **Ô tick ở đầu mỗi dòng của danh sách lô**, kèm ô chọn tất cả lô của trang. Dòng đã tick được tô nền.
- **Nút "Xóa lô đã chọn"** phía trên danh sách: bật khi có ít nhất một lô được tick và ghi luôn số lô ("Xóa 3 lô đã chọn"). Xóa cả link, kết quả và lịch sử check của các lô đó.
- **Nút "Xóa lô" ở cuối mỗi dòng** để xóa riêng một lô ngay tại danh sách.
- **Trang lô có nút "Xóa lô" ở đầu trang**, cạnh Xuất Excel và Xuất CSV. Nút ở cuối trang vẫn còn và đổi từ dòng chữ thành nút.
- Mọi lần xóa đều hỏi lại trước: câu hỏi ghi tên lô hoặc số lô, số link, và nhắc khi lô có link báo cáo đã gửi khách. Bấm Hủy thì không xóa gì.
- Chỉ xóa được lô của chính tài khoản đang đăng nhập. Lô đã xóa không khôi phục được.
- Danh sách lô vẫn vừa khung ở màn hình 1280 px sau khi thêm hai cột: tiêu đề cột dài tự xuống hai dòng.
- Mở trang danh sách vượt quá số trang (ví dụ sau khi xóa hết lô của trang cuối) thì chuyển về trang cuối còn lô.
- Không đổi cơ sở dữ liệu (APP_SCHEMA vẫn 30).

## v0.29.0 (17/12/2026)

**Check index và Check link gộp thành một mục "Check link & index".** Hai mục vốn dùng chung một bộ máy; bản này gộp giao diện, mẫu báo cáo và cách chọn kiểu check.

- **Một mục, một danh sách lô, một form tạo lô.** Menu, trang Tất cả công cụ, nút Tạo mới và trang Tổng quan chỉ còn "Check link & index" (`/link-check`). Địa chỉ `/index-check` tự chuyển về mục này. Lô cũ của cả hai mục nằm chung một danh sách.
- **Ba kiểu check:** "Tình trạng link + index link còn sống" (mặc định), "Tình trạng link + index tất cả link", "Chỉ check tình trạng link" (không tốn credit Serper). Đổi được kiểu của một lô ở Thông tin lô hoặc ngay khi check lại theo nhóm.
- **Kiểu mặc định tiết kiệm credit hơn Check index cũ:** link chết (404, 410, tên miền mất) và link chuyển hướng sang trang khác không hỏi Google. Check index cũ hỏi Google mọi link, mỗi link 1 đến 2 truy vấn.
- **Kiểu mặc định không bỏ sót link bị chặn:** link mà trang chặn công cụ (403, 429, 5xx, quá thời gian chờ) hoặc chỉ đổi http sang https, thêm bớt www vẫn được hỏi Google. Kiểu "link 2xx" của Check link cũ bỏ qua mọi link không trả mã 2xx, nên nhiều link Entity và mạng xã hội bị ghi "Không check index". Lô Check link cũ đang ở kiểu này sẽ theo cách mới từ lần check lại kế tiếp.
- **Luôn mở thử link.** Bỏ ô "Mở thử từng link" của Check index: lô nào cũng có mã trạng thái thật và chuỗi chuyển hướng, nên luôn tách được link chết, chuyển hướng, noindex khỏi "chưa index".
- **Một bố cục trang lô:** cột Mã trạng thái (kèm từng bước chuyển hướng), cột Index, lọc theo nhóm mã 2xx, 3xx, 4xx, 5xx và theo kết quả. Ghi chú của từng link nằm ngay dưới link; bỏ cột HTTP và cột Ghi chú. Bảng vừa khung ở màn hình 1280 px, không còn phải cuộn ngang để thấy cột cuối.
- **Một mẫu báo cáo** cho trang báo cáo gửi khách, Excel và CSV: STT, Link, Mã trạng thái, Ý nghĩa, Chuỗi chuyển hướng, Index, Ngày kiểm tra, Link về website khách (nếu có), Ghi chú. Link báo cáo đã gửi khách vẫn mở được và hiện theo mẫu mới.
- Chưa có API key Serper: vẫn tạo được lô ở kiểu "Chỉ check tình trạng link"; hai kiểu có check index bị khóa.
- Điện thoại: ô chọn kiểu check ở thanh check lại không còn làm trang tràn ngang.
- Giữ nguyên: API key và credit Serper, quyền dùng, lịch tự check lại 3, 7, 14, 30 ngày (mặc định không tích), sửa tay kết quả, giới hạn 2.000 link mỗi lô.
- Cơ sở dữ liệu: APP_SCHEMA 30. Thêm cột `lc_batches.origin` (loại gốc của lô: `index`, `index:0` nếu lô từng tắt mở thử link, `link`). Lô `kind = index` cũ thành lô chung với `index_mode = all`; mọi lô `check_live = 1`. Không sửa bảng `lc_links` và `lc_checks`.
- **Chưa kiểm tra được:** bước nâng cấp cơ sở dữ liệu mới chạy trên SQLite của sandbox, chưa chạy trên MariaDB. README có lệnh lưu bản sao bảng `lc_batches` trước khi cập nhật và câu lệnh trả về như cũ.

## v0.28.2 (17/12/2026)

- **Phân tích tên miền: mỗi tiêu đề cột là một nút sắp xếp nhìn thấy rõ.** Cả 9 cột đều có nút viền riêng kèm biểu tượng hai mũi tên lên xuống, không còn chỉ là dòng chữ. Nút đang dùng có nền xanh, mũi tên đậm chỉ chiều đang xếp (lên là tăng dần, xuống là giảm dần).
- Rê chuột vào nút hiện chú thích "Bấm để xếp theo …". Cách xếp, tệp xuất và đường dẫn giữ nguyên như v0.28.1.
- Màn hình hẹp hơn (khoảng 1100 px) thì chữ trong nút tự xuống dòng để bảng vẫn vừa khung; trên điện thoại bảng cuộn ngang như trước.
- Không đổi cơ sở dữ liệu (APP_SCHEMA vẫn 29), không gọi thêm API, không tốn credit.

## v0.28.1 (17/12/2026)

- **Phân tích tên miền: bấm tiêu đề cột để sắp xếp.** Xếp được theo mọi cột: Tên miền, Ref domain, Backlink, Điểm uy tín, Traffic / tháng, Từ khóa, Traffic VN, Nước chính. Bấm lần nữa để đổi chiều tăng hoặc giảm; cột đang xếp có mũi tên ▲ hoặc ▼. Bấm # để về thứ tự nhập.
- Dòng chưa có số liệu ở cột đang xếp luôn nằm cuối, dù xếp tăng hay giảm. Hai dòng bằng nhau giữ thứ tự nhập.
- Tệp xuất Excel và CSV theo đúng cột và chiều đang xem. Chuyển trang giữ nguyên cách xếp.
- Ô chọn "Xếp theo" được thay bằng tiêu đề cột. Đường dẫn cũ dạng `?sort=traffic`, `rd`, `da`, `name` vẫn chạy.
- Không đổi cơ sở dữ liệu (APP_SCHEMA vẫn 29), không gọi thêm API, không tốn credit.

## v0.28.0 (17/12/2026)

Công cụ mới **Phân tích tên miền** (nhóm Tên miền, đường dẫn `/domain-metrics`): số liệu đối thủ lấy từ Data API của SE Ranking, thay cho số ước tính từ dữ liệu mở khi cần độ chính xác cao hơn.

- **Dán danh sách tên miền (tối đa 2.000 mỗi lô), nhận bảng:** số ref domain, backlink và backlink dofollow, điểm uy tín tên miền (`domain_inlink_rank`), traffic tự nhiên ước tính mỗi tháng toàn cầu, số từ khóa, giá trị traffic (USD), traffic từ Việt Nam và nước có nhiều traffic nhất. Xếp theo traffic, ref domain, điểm uy tín hoặc tên. Xuất Excel và CSV (14 cột).
- **Chọn loại dữ liệu cần lấy để tiết kiệm credit:** ref domain và backlink 10 credit mỗi tên miền, điểm uy tín 5 credit, traffic 100 credit (bảng giá của SE Ranking đọc ngày 17/12/2026). Trang tạo lô báo số credit ước tính; lô vượt 30.000 credit hoặc vượt số dư thì bị chặn trước khi gọi API.
- **Dùng lại kết quả trong 30 ngày:** tên miền đã lấy ở lô nào cũng được chép sang lô mới mà không gọi API và không tốn credit (SE Ranking làm mới dữ liệu mỗi tháng).
- **Chạy nền:** ref domain và điểm uy tín gửi theo nhóm 100 tên miền, traffic gửi từng tên miền. Trang lô đang mở tự chạy và cập nhật từng dòng; đóng trang thì cron mỗi phút chạy tiếp.
- **Giãn cách 1,2 giây giữa hai yêu cầu bất kỳ** (tài khoản dùng thử: tối đa 1 yêu cầu mỗi giây). Cron, trang đang mở, nút kiểm tra số dư và lệnh kiểm tra xếp chung một hàng nên không gọi chồng lên nhau.
- **Tự dừng khi API từ chối:** khóa sai, hết credit, tài khoản không có quyền Data API thì mọi lô dừng và hiện thông báo, quản trị viên bấm "Cho các lô chạy tiếp" sau khi xử lý. Gọi quá nhanh (HTTP 429) thì nghỉ 1 đến 15 phút rồi tự chạy tiếp. API lỗi 3 lần liên tiếp thì nghỉ 5 phút rồi thử lại một yêu cầu. Kết quả đã lấy luôn được giữ.
- **Trang Cài đặt SE Ranking** (chỉ quản trị viên, `/settings/seranking`): dán API key (mã hóa khi lưu, không hiển thị lại), mức credit tối đa cho một lô, nút kiểm tra khóa và số dư (0 credit).
- Lệnh `php bin/seranking-check.php` kiểm tra khóa và thử lấy dữ liệu 2 tên miền (khoảng 130 credit; thêm `--free` thì chỉ kiểm tra khóa và số dư). Lệnh không in khóa.
- Tên miền con được gộp về tên miền gốc (blog.tenmien.com thành tenmien.com); traffic lấy gồm cả tên miền con.
- Lô của ai người đó xem; quản trị viên xem được mọi lô.
- Điều khoản API của SE Ranking (bản 03/03/2026) cho lưu kết quả để dùng nội bộ và làm báo cáo cho khách; không bán lại, không phát tán hàng loạt.
- Cơ sở dữ liệu: APP_SCHEMA 29, thêm bảng `sr_batches`, `sr_items`, `sr_domains`.
- **Chưa kiểm tra được:** bản này chạy với máy chủ giả lập dựng theo tài liệu API; chưa gọi API thật của SE Ranking và chưa chạy trên MariaDB. Sau khi cài, chạy `php bin/seranking-check.php` trên VPS để xác nhận.

## v0.27.5 (17/12/2026)

- **Quét Google Maps có dòng lưu ý về việc Google chặn:** "khi lượt quét bị treo vì Google chặn, hãy bấm Tạm dừng và chạy lại vào ngày hôm sau. Chạy lại sớm dễ bị chặn lâu hơn." Dòng này hiện ở trang Quét Google Maps (dưới đoạn giới thiệu) và ở trang lượt quét đang chạy.
- Thông báo "Google đang giới hạn máy chủ" đổi lời khuyên từ "chờ vài giờ" thành: bấm Tạm dừng ở lượt quét đang chạy và chạy lại vào ngày hôm sau.
- **Khi đang bị giới hạn, trang lượt quét có nút Tạm dừng.** Trước đây lúc bị giới hạn trang không hiện nút này. Cách chạy lại vào hôm sau: quản trị viên bấm Chạy tiếp ở thông báo, rồi bấm Quét tiếp ở lượt quét. Công cụ vẫn không tự chạy lại sau khi bị giới hạn, và không tìm cách vượt qua giới hạn của Google.
- Google không công bố thời gian giới hạn; trang hỗ trợ của Google chỉ nói việc chặn tự hết sau khi các yêu cầu tự động dừng lại. Công cụ chưa từng bị giới hạn nên chưa có số đo riêng.
- Không đổi cơ sở dữ liệu (APP_SCHEMA vẫn 28).

## v0.27.4 (17/12/2026)

Làm rõ mục "Ngoài khu vực" của Quét Google Maps, theo lượt quét thật đầu tiên (từ khóa cà phê, tỉnh Nghệ An, 17/12/2026).

- **Vì sao có địa điểm ngoài khu vực.** Trong 200 địa điểm đầu của mục này ở lượt quét trên: 126 ở Thanh Hóa, 31 ở Hà Tĩnh, 2 ở Lào (ô sát ranh giới có một phần đất của nơi bên cạnh, Google trả mọi địa điểm trong cả ô), và 28 ở Gia Lai cùng vài địa điểm ở Bình Dương, Quảng Nam, Cần Thơ (ở ô ít kết quả, Google thêm địa điểm ở nơi khác). Không địa điểm nào trong số đó có địa chỉ Nghệ An.
- **Mục "Ngoài khu vực" có dòng giải thích** và được tách thành hai nhóm: **"Sát ranh giới (trong 5 km)"** hiện mặc định, **"Ở xa"** bấm mới hiện. Mỗi địa điểm ngoài khu vực ghi thêm "Cách ranh giới …".
- Tệp xuất Excel và CSV có thêm cột "Cách ranh giới (km)". Tệp vẫn theo mục đang xem: xuất ở các mục trong khu vực thì không có địa điểm ngoài khu vực.
- **Không đổi cách quét.** Số lượt gọi Google, con số "Địa điểm trong khu vực", việc tìm email và cách chia ô giữ nguyên. Công cụ vẫn quét kỹ ô sát ranh giới như trước để không sót địa điểm trong khu vực nằm gần ranh giới.
- Khoảng cách được tính tới đường ranh giới lấy từ OpenStreetMap (khu vực không có đường ranh giới thì tính tới khung chữ nhật). Địa điểm không có tọa độ nằm ở nhóm "Ở xa".
- Cơ sở dữ liệu: APP_SCHEMA 28, thêm cột `gm_places.out_m`. Với lượt quét đã có, khoảng cách được tính ở lần mở trang lượt quét đầu tiên sau khi cập nhật.

## v0.27.3 (17/12/2026)

- **Check index: ô "Tự check lại link chưa index sau 3, 7, 14, 30 ngày" không còn được tích sẵn** khi tạo lô mới. Lô nào cần tự check lại thì tích ô này trước khi bấm "Tạo lô và bắt đầu check", hoặc bật sau trong phần sửa của lô đó (khi bật sau, công cụ hẹn lịch cho các link đã check theo kết quả hiện tại). Các lô đã tạo giữ nguyên lựa chọn cũ. Trang Check link vốn đã không tích sẵn.
- **Tài liệu:** từ 17/12/2026 tool chạy trên VPS 116.118.2.13 (chuyển từ VPS 103.195.238.177). README và chú thích trong `deploy/deploy-tool.sh` ghi theo máy mới; các mục "Nâng cấp lên …" của những bản cũ giữ nguyên tên máy lúc đó.
- Không đổi cơ sở dữ liệu (APP_SCHEMA vẫn 27).

## v0.27.2 (16/12/2026)

Chỉnh Quét Google Maps theo kết quả `maps-check` đầu tiên của v0.27.1 trên VPS (22:31 ngày 16/12/2026).

- **Điều đã đo được trên Google thật:**
  - Trang đưa link không có chữ ký: gọi nguyên văn đọc được 20 địa điểm; dựng yêu cầu từ mẫu cũng được nhận (cùng khung nhìn trùng 20/20, trang 2 cho 20 địa điểm khác, zoom 16 cho 20 địa điểm). Lật trang hoạt động.
  - Trang đưa link có chữ ký (`sig`): gọi nguyên văn trả HTTP 200 nhưng nội dung không ở dạng dữ liệu đọc được.
  - Cùng một máy chủ, trang có lúc đưa loại này, có lúc loại kia: 3 lần công cụ mở trang thì 2 lần có chữ ký, 1 lần không; 5 lần mở bằng lệnh curl đều không có chữ ký. Số lần còn quá ít để biết tỷ lệ thật.
- **Trang đưa link có chữ ký thì bỏ qua.** Công cụ thử gọi loại link này một lần; khi nội dung không đọc được thì ghi nhớ 6 giờ và không gọi nữa, ô chờ lượt sau, không tính là lỗi. Công cụ không tìm cách giải mã nội dung đó, và vẫn không tạo, sửa hay bỏ chữ ký.
- **Khi Google chỉ còn đưa link có chữ ký** (10 trang liên tiếp), mọi lượt quét nghỉ 3 giờ rồi tự thử lại. Trang Quét Google Maps hiện thông báo và giờ thử lại; lượt quét giữ nguyên kết quả đã có.
- **Mẫu yêu cầu giữ tối đa 6 giờ** (trước là 30 phút), bị Google từ chối thì bỏ ngay. Nhờ vậy công cụ ít phải mở trang Google Maps hơn: một lượt quét thường chỉ mở trang một hai lần.
- `maps-check`: mở trang ở zoom 14 và zoom 16, gọi link của từng trang, rồi thử dựng từ mẫu bằng trang nào đưa link không có chữ ký (bản trước bỏ qua bước này nếu trang đầu có chữ ký). Khi một câu trả lời không đọc được, lệnh in kiểu nội dung và 16 byte đầu. Kết quả được ghi nhớ để lượt quét dùng luôn (mẫu, và việc bỏ qua link có chữ ký).
- "Cài đặt của quản trị viên" có thêm dòng thống kê: số trang Google Maps đã mở theo mức zoom, bao nhiêu trang đưa link có chữ ký.
- **Lưu ý về độ bền:** cách quét miễn phí này dựa vào việc Google còn đưa link không có chữ ký. Nếu Google chuyển hẳn sang link có chữ ký, công cụ sẽ tự nghỉ như trên và đường quét từ máy chủ đóng lại; khi đó cần hướng khác (tiện ích Chrome, hoặc hạn mức miễn phí của Google Places API).
- Không đổi cơ sở dữ liệu (APP_SCHEMA vẫn 27).

## v0.27.1 (16/12/2026)

Sửa Quét Google Maps sau lần chạy thật đầu tiên trên VPS: bản v0.27.0 nhận HTTP 400 ở mọi yêu cầu dữ liệu.

- **Nguyên nhân:** trang Google Maps có lúc đưa link dữ liệu kèm chữ ký (tham số `sig`), có lúc không. Bản v0.27.0 coi mọi link là mẫu rồi sửa tâm ô, mức zoom và vị trí trang; với link có chữ ký, Google từ chối yêu cầu đã sửa. Lệnh `maps-check` lúc 21:52 nhận link có chữ ký; hai file mẫu lấy bằng curl lúc 20:53 và 21:56 thì không.
- **Cách gọi mới, hai chế độ, công cụ tự chọn cho từng ô:**
  - **Link của trang, nguyên văn.** Với mỗi ô, công cụ mở trang Google Maps đúng khung nhìn của ô (từ khóa, tâm, mức zoom) rồi gọi đúng link dữ liệu trang đó đưa ra, không đổi ký tự nào. Dùng được với cả link có chữ ký lẫn không. Tốn 2 lượt gọi mỗi ô và không lật trang được, nên ô đông địa điểm được chia sâu tới mức zoom 18.
  - **Dựng từ mẫu.** Chỉ khi trang đưa link không có chữ ký: link đó làm mẫu trong 30 phút, công cụ đổi từ khóa, tâm ô, mức zoom, vị trí trang (1 lượt gọi mỗi trang kết quả, lật trang được).
  - Công cụ không bao giờ tự tạo, sửa hay bỏ chữ ký. Nếu Google từ chối yêu cầu dựng từ mẫu hai lần liên tiếp, cách này tự tắt 6 giờ và mọi ô đi theo link của trang.
- **Kiểm tra khung nhìn:** trang Google Maps không mở đúng vị trí của ô thì ô đó tính là lỗi (lượt quét dừng sau 6 lỗi liên tiếp, kèm lý do); trang không nhận mức zoom sâu hơn thì công cụ thôi chia nhỏ ô đó.
- `php bin/maps-check.php` viết lại, gửi 5 đến 7 yêu cầu: mở trang ở zoom 14 và gọi link nguyên văn; nếu link không có chữ ký thì thử thêm dựng từ mẫu (cùng khung nhìn, trang 2, zoom 16); mở trang ở zoom 16 và gọi link nguyên văn. Dòng KẾT QUẢ ghi rõ cách nào hoạt động và link có chữ ký hay không.
- Trang chọn khu vực ước tính số lượt gọi theo cách đang dùng (gấp đôi khi phải đi theo link của trang). Khung "Cài đặt của quản trị viên" ghi cách gọi hiện tại.
- Mẫu `pb` của Google đã thêm một trường mới so với 20:53 (`!105m1!1b1`); công cụ đọc mẫu từ trang nên không cần sửa gì cho thay đổi này. Bộ đọc dữ liệu đọc đúng 20/20 địa điểm của file mẫu mới.
- Mốc dừng 30.000 lượt gọi của một lượt quét nay tính theo từng lượt gọi (trước đây có thể bị bỏ qua ở ô tốn 2 lượt gọi).
- Chưa kiểm chứng trên Google thật: link có chữ ký gọi nguyên văn có trả dữ liệu không (ba lần gọi nguyên văn thành công đều là link không chữ ký), và yêu cầu dựng từ mẫu không chữ ký có được nhận không. `maps-check` trả lời cả hai câu.
- APP_SCHEMA 27, tự nâng cấp khi mở tool: thêm cột `gm_cells.link`, `gm_cells.link_at`.

## v0.27.0 (16/12/2026)

Công cụ mới **Quét Google Maps** (nhóm Khách hàng, menu bên trái): gom mọi địa điểm của một từ khóa hoặc danh mục trong một khu vực, để tìm khách hàng. Miễn phí: không dùng API trả phí, không cần Chrome, không cần cài thêm gì trên VPS.

- **Dữ liệu của mỗi địa điểm:** tên, danh mục, số điện thoại, website, số sao, số đánh giá, địa chỉ, tọa độ, link mở trên Google Maps. Email lấy qua công cụ Tìm email website (xem dưới). Nội dung từng đánh giá của khách chưa có ở bản này.
- **Cách dùng:** nhập khu vực (tỉnh, thành phố, phường xã, quốc gia) và tối đa 20 từ khóa → chọn đúng khu vực trong danh sách OpenStreetMap tìm được (có hình ranh giới, diện tích, số ô và thời gian ước tính) → Bắt đầu quét. Kết quả hiện dần trong lúc quét; đóng trang thì cron vẫn chạy tiếp.
- **Cách quét:**
  - Ranh giới khu vực lấy từ OpenStreetMap (Nominatim), miễn phí.
  - Khu vực chia thành lưới ô. Mỗi ô, công cụ hỏi đúng đường dữ liệu mà trang Google Maps tự dùng, 20 địa điểm mỗi lượt. Mẫu yêu cầu đọc từ chính trang Google Maps và làm mới mỗi 30 phút, nên khi Google đổi mẫu thì công cụ đổi theo.
  - Ô còn đầy kết quả thì lật trang hoặc chia thành 4 ô nhỏ hơn (tới mức zoom 16, khoảng 1,8 × 1,4 km); ô thưa chỉ tốn một lượt gọi. Nếu Google không nhận lật trang, công cụ tự chuyển sang chỉ chia ô và chia sâu thêm 2 mức.
  - Địa điểm trùng gộp theo mã của Google. Địa điểm nằm ngoài ranh giới được giữ ở tab riêng "Ngoài khu vực" (sai số ranh giới cho phép: 300 m).
- **Bảng kết quả:** tab Trong khu vực / Có website / Chưa có website / Có điện thoại / Có email / Ngoài khu vực; lọc theo từ khóa; xếp theo số đánh giá, số sao, tên; tìm theo tên, địa chỉ, số điện thoại; xuất Excel và CSV theo đúng bộ lọc đang xem.
- **Email:** nút "Tìm email cho N website" gửi các website riêng của lượt quét (bỏ Facebook, Zalo, sàn, trang đặt chỗ) sang Tìm email website, tối đa 1.000 website mỗi lần. Email tìm được hiện ngay trong cột Email của bảng và trong file xuất.
- **Giới hạn để không làm phiền Google và không tốn tài nguyên VPS:**
  - Mỗi lúc một yêu cầu cho cả hệ thống (kể cả khi nhiều người cùng quét), cách nhau 5 giây (đổi được, không thấp hơn 3 giây). Trần 5.000 lượt gọi mỗi ngày (đổi được). Mỗi tài khoản chạy tối đa 5 lượt quét cùng lúc; một lượt quét dừng ở 30.000 lượt gọi.
  - Khi Google báo giới hạn (HTTP 429, HTTP 403, trang `/sorry/`, trang xác minh), mọi lượt quét dừng ngay và **không tự chạy lại**. Quản trị viên bấm "Chạy tiếp" (bấm được sau 30 phút). Công cụ không giải CAPTCHA, không đổi IP, không giả dấu vân tay trình duyệt.
  - Lỗi tạm thời (HTTP 5xx, mất kết nối): thử lại ô đó sau 1 phút và 5 phút, lần thứ ba thì bỏ qua ô (có nút "Quét lại các ô lỗi"). Sáu lỗi liên tiếp thì lượt quét dừng và ghi lý do, ví dụ khi Google đổi cấu trúc dữ liệu.
  - Mỗi lượt gọi là một yêu cầu HTTP khoảng 200 KB, không mở trình duyệt. Yêu cầu không gửi cookie; User-Agent có ghi tên công cụ.
- **Quyền dùng:** mặc định chỉ quản trị viên. Trang Quét Google Maps → "Cài đặt của quản trị viên" có ô bật cho mọi tài khoản, giãn cách và trần mỗi ngày. Mỗi tài khoản chỉ thấy lượt quét của mình.
- Lệnh `php bin/maps-check.php ["từ khóa" vĩ-độ kinh-độ]` gửi 4 yêu cầu thử từ VPS và in kết quả từng bước: đọc mẫu, trang 1, trang 2 (lật trang có hoạt động không), ô nhỏ.
- **Lưu ý:** điều khoản của Google không cho phép thu thập tự động; rủi ro thực tế là địa chỉ IP của VPS bị Google giới hạn tạm thời. Dữ liệu là thông tin doanh nghiệp tự công bố; dùng để liên hệ, chăm sóc khách hàng, không gửi tin hàng loạt khi chưa được đồng ý.
- Đã kiểm tra với một câu trả lời thật của Google Maps (20 địa điểm nha khoa ở Vinh, lấy từ VPS ngày 16/12/2026) và với máy giả lập 730 địa điểm. Chưa quét thật một khu vực nào từ VPS: ngưỡng giới hạn của Google và việc lật trang trên dữ liệu thật cần xem ở lần chạy đầu.
- APP_SCHEMA 26, tự nâng cấp khi mở tool: thêm 4 bảng `gm_scans`, `gm_cells`, `gm_places`, `gm_drafts`.

## v0.26.0 (12/12/2026)

Bốn phần: nhận biết trang phân trang, kiểm tra tệp robots.txt và sitemap, tệp CSS / JavaScript bị robots.txt chặn, và dựng trang bằng Chrome (render JavaScript). Tổng số mục kiểm tra: 99 (thêm 18).

- **Nhận biết trang phân trang.** Trang 2 trở đi của một chuỗi (`/page/N/`, `/trang/N/`, `/comment-page-N/`, `?page=N`, `?paged=N`, và `/bài-viết/N/` khi thẻ `rel="prev"` trỏ về phần trước của chính bài đó) được đánh dấu riêng.
  - Ở các trang này công cụ không báo nữa: trùng title, trùng mô tả, trùng H1, không có trong sitemap, title và mô tả dài hoặc ngắn, thiếu mô tả, nội dung mỏng, trang nằm sâu, URL có tham số (khi tham số chỉ là số trang). Lý do: các lỗi này do khuôn của trang đầu sinh ra, sửa ở trang đầu là đủ; tài liệu Google cho phép các trang trong chuỗi dùng chung title và mô tả.
  - Bài viết thường của WordPress có `rel="prev"` trỏ tới bài liền trước không bị coi là phân trang.
  - Tab Audit có một dòng "Phân trang: N trang…" kèm link xem danh sách (tab Trang, bộ lọc `?f=paged`). Trang chi tiết URL ghi "Trang N của chuỗi …".
  - Mục mới **Trang phân trang đặt canonical về trang đầu** (mức Trung bình): Google khuyên mỗi trang trong chuỗi có canonical riêng.
- **robots.txt và sitemap, xét cả tệp** (nhóm tiêu chí mới, báo ở trang chủ). Công cụ vốn đã đọc hai tệp này ở đầu mỗi lần quét, nên không tốn thêm yêu cầu nào:
  - robots.txt trả lỗi máy chủ hoặc không tải được (Cao); robots.txt chặn cả website (Cao); robots.txt có dòng Google không dùng (Thấp): quy tắc đứng trước dòng User-agent đầu tiên, chỉ thị Noindex, dòng gõ sai, dòng Sitemap không ghi địa chỉ đầy đủ, tệp quá 500 KiB, tệp trả về HTML.
  - Không tìm thấy sitemap (Trung bình); sitemap chưa được khai trong robots.txt (Thấp); tệp sitemap không đọc được (Trung bình); tệp vượt 50.000 URL hoặc 50 MB (Trung bình); sitemap có URL thuộc tên miền khác (Thấp); ngày lastmod không đáng tin (Thấp): sai định dạng, ở tương lai, hoặc cả tệp cùng một giờ.
  - Tổng quan có khung "robots.txt và sitemap": tình trạng robots.txt, từng tệp sitemap (nguồn, số địa chỉ, tình trạng) và các điểm cần xem.
  - Trình đọc sitemap nhận thêm tệp nén `.xml.gz` và tệp văn bản mỗi dòng một URL.
- **CSS hoặc JavaScript bị robots.txt chặn** (Trung bình): tệp trong `<link rel="stylesheet">` và `<script src>` trên tên miền của website, kể cả tên miền con (đọc robots.txt của tối đa 5 tên miền con mỗi lần quét). Tệp của bên thứ ba không xét.
- **Dựng trang bằng Chrome (render JavaScript)**, mặc định tắt. Quản trị viên bật cho từng website ở Tổng quan → Phạm vi quét, bằng cách nhập số trang dựng mỗi lần quét (tối đa 300). Cần cài Chrome trên VPS, xem README.
  - Sau khi đọc HTML, công cụ mở từng trang bằng Chrome không giao diện rồi so HTML gốc với trang sau khi JavaScript chạy. 7 mục kiểm tra mới (nhóm "JavaScript"): nhiều nội dung chỉ có sau khi chạy JavaScript; link nội bộ chỉ có sau khi chạy JavaScript; JavaScript thêm noindex (Cao nếu URL có trong sitemap); JavaScript đổi hoặc chèn canonical; JavaScript đổi title, mô tả, H1; trang tự chuyển hướng bằng JavaScript; trang có lỗi JavaScript khi tải.
  - Link chỉ có sau khi dựng được đưa vào sơ đồ link nội bộ và danh sách quét, nên website dựng menu hoặc danh sách bài bằng JavaScript vẫn được quét đủ.
  - Trang chi tiết URL có bảng "Trang sau khi dựng bằng Chrome": HTML gốc và bản đã dựng đặt cạnh nhau, tô dòng khác nhau, kèm link do JavaScript tạo và lỗi JavaScript.
  - Quét lại theo danh sách URL cũng dựng lại các trang đó.
  - Các mục kiểm tra khác (title, mô tả, nội dung mỏng…) vẫn tính theo HTML máy chủ trả về. Độ tương phản màu chưa làm.
- **Giới hạn tài nguyên của phần dựng trang:**
  - Chỉ cron (dòng lệnh) mở Chrome; yêu cầu web không bao giờ mở. Mỗi lúc một trình duyệt, một tab; không tải ảnh, video, font, khung nhúng; mỗi trang chờ tối đa 12 giây; mỗi lượt cron dựng tối đa khoảng 25 giây rồi tắt Chrome.
  - Không mở Chrome khi RAM trống dưới 500 MB hoặc tải CPU cao; chờ quá 10 phút thì bỏ phần dựng trang của lần quét đó (ghi lý do ở khung Phạm vi quét), các phần khác của lần quét vẫn xong bình thường.
  - Khi cron chạy bằng root, Chrome chạy dưới tài khoản `nobody` (lệnh `setpriv`). Yêu cầu của trang tới mạng nội bộ của máy chủ bị chặn theo cùng quy tắc với trình quét; service worker bị tắt.
  - Đo trên máy thử (2 nhân, trang mẫu nội bộ): khoảng 0,8 đến 1,5 giây mỗi trang, Chrome dùng khoảng 300 MB RAM. Website thật sẽ chậm hơn, tùy tốc độ trang.
- Cài đặt có khung "Dựng trang bằng Chrome": máy chủ đã sẵn sàng chưa, phiên bản Chrome, số website đang bật, lệnh cài. Lệnh `php bin/render-check.php [URL]` kiểm tra máy chủ và dựng thử một trang.
- Sửa: bảng "Việc nên làm trước" ở Tổng quan làm cả trang bị cuộn ngang trên điện thoại.
- APP_SCHEMA 25, tự nâng cấp khi mở tool: thêm bảng `renders`; thêm cột `urls.paged`, `sites.render_max`, `sites.crawl_files`.

## v0.25.0 (11/12/2026)

Ba phần bổ sung sau khi so sánh với Screaming Frog và WebSite Auditor. Tổng số mục kiểm tra: 81.

- **Phạm vi quét của từng website** (Tổng quan → Phạm vi quét):
  - "Chỉ quét các đường dẫn" và "Bỏ qua các đường dẫn", mỗi dòng một mẫu. Mẫu bắt đầu bằng `/` so từ đầu đường dẫn, `*` là chuỗi bất kỳ, `$` là hết địa chỉ (giống robots.txt). Mẫu khác chỉ cần có trong địa chỉ.
  - "Độ sâu tối đa": số bước đi theo link tính từ trang chủ.
  - Áp dụng từ lần quét toàn bộ kế tiếp. URL ngoài phạm vi bị bỏ khỏi danh sách trang, cùng trạng thái xử lý đã đặt cho chúng. Trang chủ luôn được quét.
- **Quét lại theo danh sách URL**, để kiểm tra một nhóm trang sau khi sửa mà không quét cả website:
  - Lịch sử quét → "Quét lại theo danh sách URL": dán tối đa 200 URL của website.
  - Trang của từng loại lỗi: tích các URL rồi bấm "Quét lại URL đã tích".
  - Trang chi tiết URL: nút "Quét lại trang này".
  - Công cụ đọc lại đúng các trang đó, cập nhật lỗi của chúng và các lỗi so sánh giữa các trang (trùng title, link hỏng, hreflang…). Không đọc lại sitemap, không đi theo link mới, không hỏi lại Google về mọi trang.
  - Lịch sử quét có thêm một dòng mang nhãn "Quét lại N URL", so được với lần trước như mọi lần quét.
- **Tìm & trích dữ liệu** (tab Trang → Tìm & trích dữ liệu): tối đa 10 quy tắc mỗi website, 5 loại:
  - Có chứa, Không chứa: một chuỗi trong mã HTML.
  - Regex: trích phần trong ngoặc đầu tiên.
  - CSS selector: trích chữ của phần tử, hoặc một thuộc tính khi viết `selector@thuộc_tính`.
  - XPath.
  - Kết quả theo từng quy tắc: trang khớp, số lần, tối đa 5 giá trị trích được, xuất CSV. Quy tắc chạy trong lúc quét, nên kết quả có sau lần quét kế tiếp hoặc sau khi quét lại vài URL.
- **Có ảnh hỏng** (mức Trung bình): ảnh trả 404 hoặc 410, hoặc tên máy chủ của ảnh không còn. Lỗi 5xx, 403 và hết giờ chờ không tính.
- **Tệp CSS hoặc JavaScript không tải được** (mức Trung bình): cùng tiêu chí như ảnh. Mỗi tệp hỏi một lần mỗi lần quét, tối đa 300 tệp.
- Lượt đo ảnh mỗi lần quét tăng từ 300 lên 600 ảnh, mỗi trang từ 8 lên 12 ảnh mới, để phát hiện ảnh hỏng đủ rộng. Lần quét website nhiều ảnh dài thêm vài phút.
- APP_SCHEMA 24, tự nâng cấp khi mở tool: thêm bảng `cx_rules`, `cx_hits`, `res_checks`; thêm cột `sites.scope_include`, `sites.scope_exclude`, `sites.max_depth`, `img_sizes.status`, `img_sizes.at`.

## v0.24.0 (11/12/2026)

Thêm 7 loại kiểm tra (tổng 79). Phần này đọc từ HTML trong lần quét như cũ: không cần Chrome, không tốn thêm tài nguyên đáng kể.

- **Khả năng tiếp cận (WCAG 2.2, phần đọc được từ HTML)**, nằm trong nhóm tiêu chí mới "Khả năng tiếp cận (WCAG)", đều ở mức Thấp:
  - **Chặn phóng to trên điện thoại:** viewport có user-scalable=no hoặc maximum-scale nhỏ hơn 2 (tiêu chí 1.4.4).
  - **Ô nhập liệu không có nhãn:** không có label, aria-label, title hay placeholder (1.3.1, 4.1.2). Bỏ qua ô ẩn và ô chống spam.
  - **Nút không có tên đọc được:** ví dụ nút chỉ có biểu tượng (4.1.2).
  - **Iframe không có tiêu đề** (4.1.2).
  - **Trang không khai báo ngôn ngữ (lang)** (3.1.1). Trang có hreflang đã được báo ở mục lang không khớp hreflang.
  - **Có tabindex lớn hơn 0** (2.4.3).
  - Độ tương phản màu chưa kiểm tra, vì cần chạy trình duyệt.
- **Kiểm tra chính tả title, meta description và H1** (mức Thấp, theo câu hỏi tự đánh giá nội dung của Google):
  - Dùng từ điển Hunspell (đọc bằng PHP trong app/Spell.php, không cần cài chương trình hunspell), theo ngôn ngữ của trang. Có tiếng Anh (en_US, en_GB: chấp nhận cả licence lẫn license) và tiếng Tây Ban Nha; trang tiếng Tây Ban Nha chấp nhận cả từ tiếng Anh. Không kiểm tra tiếng Việt.
  - Có gợi ý từ đúng, ví dụ "recieve → receive", "regulaton → regulation".
  - Tự bỏ qua: viết tắt (FCA, MT4), từ có chữ hoa giữa từ (cTrader), từ trong tên miền, và tên riêng. Tên riêng là từ viết hoa giữa câu trong mô tả, hoặc từ lặp ở từ 2 trang mà không giống từ nào trong từ điển, như tên sàn. Lỗi gõ lặp do mẫu tiêu đề vẫn được báo.
  - Cài đặt có mục "Kiểm tra chính tả": xem từ điển nào đang có trên máy chủ, và nhập danh sách từ bỏ qua dùng chung cho mọi website.

## v0.23.0 (11/12/2026)

Thêm 6 loại kiểm tra (tổng 72) và cảnh báo lỗi mức Cao mới. Tất cả chạy trong lần quét như cũ, chỉ thêm 4 lượt tải trang chủ mỗi lần quét.

- **Thiếu thẻ viewport cho điện thoại** (Trung bình, theo Google): trang không có `<meta name="viewport">`, hoặc thẻ không có `width=device-width`. Nằm trong nhóm mới "Điện thoại và mạng xã hội".
- **Thiếu thẻ chia sẻ mạng xã hội** (Thấp): thiếu og:title, og:description hoặc og:image, hoặc og:image không phải địa chỉ đầy đủ. Chi tiết ghi thêm nếu thiếu twitter:card.
- **Ảnh lớn chưa dùng định dạng mới** (Thấp): ảnh từ 50 KB trở lên mà máy chủ vẫn trả JPEG, PNG, GIF hoặc BMP.
  - Công cụ hỏi ảnh giống trình duyệt (báo nhận được WebP/AVIF), nên CDN tự đổi định dạng không bị báo nhầm.
  - Dùng chung các ảnh đã đo dung lượng.
- **Có thể là soft 404** (Trung bình, theo Google): trang trả 200 nhưng có một trong hai dấu hiệu:
  - thẻ body có class `error404` (trang 404 của WordPress);
  - title hoặc H1 có cụm "not found", "404", "không tìm thấy", "no encontrada"… và nội dung dưới 250 từ.
- **Các biến thể tên miền chưa về một địa chỉ** (Trung bình, theo Google): công cụ mở trang chủ ở 4 dạng (http/https × có/không www). Báo khi:
  - một dạng trả 200 mà không chuyển về địa chỉ chính;
  - chuyển hướng bằng mã tạm thời;
  - hoặc qua từ 3 bước.
- **Thuộc tính lang không khớp hreflang** (Thấp): trang có hreflang trỏ về chính nó nhưng `<html lang>` thiếu hoặc khác ngôn ngữ (ví dụ bản ES vẫn để lang="en-US").
- **Cảnh báo lỗi mức Cao mới.** Sau mỗi lần quét, kể cả lần tự quét mỗi 7 ngày, công cụ so với lần trước:
  - Tổng quan của website hiện khung đỏ liệt kê tối đa 5 lỗi, có link "So với lần quét trước" và nút "Đã xem".
  - Danh sách website hiện nhãn "+N mới" ở cột lỗi mức cao.
  - Lỗi đã chọn Không xử lý không tính.
- Bảng `img_sizes` thêm cột `ctype` (APP_SCHEMA 23, tự nâng cấp khi mở tool).

## v0.22.5 (11/12/2026)

- **Tách các trang đã gỡ noindex nhưng Google chưa thu thập lại.** Ở Cơ hội từ Google → Google chưa index, các trang Google báo "bị loại do thẻ noindex" giờ được chia thành hai nhóm, theo thời điểm Google thu thập so với lần công cụ đọc trang:
  - **Đã gỡ noindex, Google chưa thu thập lại:** trang đã sửa xong, chỉ cần báo Google. Nhóm này đứng đầu, có viền cam và nút "Mở trong Nạp index".
  - **Google vẫn thấy noindex:** Google thu thập sau lần quét mà vẫn thấy noindex. Thường do noindex chèn bằng JavaScript, plugin cache trả bản cũ, hoặc header chỉ gửi cho Googlebot.
- Nạp index có bộ lọc mới "Đã gỡ noindex, Google chưa thu thập lại", đi kèm hướng dẫn (gửi lại sitemap, yêu cầu index từng trang quan trọng). Bộ lọc vẫn giữ sau khi bấm các nút hàng loạt. Cột "Google nói" dùng cùng hai nhãn mới.
- **Báo rõ khi website chưa đo chuyển đổi.** Hai nhóm "Có traffic nhưng không chuyển đổi" và "Trang ra chuyển đổi chưa lên top 3" không còn hiện số 0 dễ gây hiểu lầm:
  - Menu trái và thẻ ở Tổng quan hiện "–" (chưa đo chuyển đổi).
  - Trang nhóm giải thích lý do: chưa kết nối GA4, chưa có số liệu, GA4 không có sự kiện chính nào, hoặc chưa có chuyển đổi từ tìm kiếm tự nhiên.
  - Kèm 4 bước tạo sự kiện chính, có lưu ý riêng cho link affiliate qua đường dẫn chuyển hướng /go/.
- Ô Google Analytics 4 ở Tổng quan cảnh báo khi GA4 chưa ghi nhận sự kiện chính nào.

## v0.22.4 (11/12/2026)

- Bớt 3 loại báo nhầm khi quét website (gặp khi audit brokerdossier.com):
  - **Link nội bộ gắn nofollow:** không tính link tới đường dẫn robots.txt đã chặn, ví dụ link affiliate `/go/…`. Google không thu thập các đường dẫn này nên nofollow ở đó là cố ý.
  - **Có link nội bộ trỏ tới trang lỗi:** không tính đường dẫn `/cdn-cgi/…` của Cloudflare (che email, kiểm tra bot). Trình quét cũng không đi theo các đường dẫn này nữa.
  - **URL kèm tham số theo dõi** (`utm_*`, `gclid`, `fbclid`, `msclkid`…): trình quét đi theo địa chỉ gốc, nên `/trang/?utm_source=…` không còn bị tính là một trang riêng. Trước đây trang như vậy sinh lỗi hreflang thiếu thẻ đáp lại, title trùng hoặc nội dung trùng.
  - Ở lần quét đầu tiên sau khi nâng cấp, các URL kèm tham số theo dõi do bản quét cũ lưu lại được xóa khỏi danh sách trang, cùng trạng thái xử lý đã đặt cho chúng.

## v0.22.3 (11/12/2026)

- Vùng nội dung giãn hết chiều rộng màn hình (bỏ giới hạn 1.240 px): màn hình lớn hiện được nhiều cột, bảng ít phải cuộn ngang. Đoạn chữ giải thích, hướng dẫn giữ tối đa 120 ký tự mỗi dòng cho dễ đọc; biểu đồ hiệu suất cao tối đa 340 px (màn rất rộng thì biểu đồ nằm giữa).

## v0.22.2 (11/12/2026)

- Tiêu đề nhóm rõ hơn: menu trái (Website & audit, Index & backlink, Từ khóa, Content, Tên miền…) chữ sáng, đậm, có vạch màu và đường kẻ ngăn nhóm; menu Cơ hội từ Google (Hiệu suất, Nội dung, Index & kỹ thuật, Toàn website) thành dải tiêu đề nền xám nhạt, chữ đậm, vạch màu riêng mỗi nhóm (xanh, cam, đỏ, xanh lá).

## v0.22.1 (11/12/2026)

- Giao diện các tab của website (Tổng quan, Việc nên làm, Cơ hội từ Google, Audit kỹ thuật, Trang, Nạp index, Từ khóa, Lịch sử quét): dạng nút có biểu tượng trong khung trắng, tab đang mở tô màu chính chữ trắng, chữ các tab khác đậm hơn cho dễ đọc; không còn thanh cuộn ngang trên máy tính (hẹp thì xuống dòng); trên điện thoại vuốt ngang và tự cuộn tới tab đang mở.
- Các thanh chọn nhỏ (lọc trạng thái, Danh sách trang / Tốc độ / Sơ đồ, lọc link ra ngoài…): nền rõ hơn, mục đang chọn chữ xanh đậm có bóng, số đếm hiện dạng nhãn tròn.
- Menu bên trái của Cơ hội từ Google: mục đang mở có vạch xanh bên trái và số đếm nền xanh; tiêu đề nhóm rõ hơn. Thêm viền nổi khi dùng phím Tab.

## v0.22.0 (11/12/2026)

- **Tối ưu content / Chấm điểm theo từ khóa** (`/content`, nhóm Content, hai công cụ chuyển từ "Sắp có" sang dùng được): so một bài với 10 kết quả tự nhiên đứng đầu Google.
  - Hỏi Google qua Serper (1 credit, dùng chung tài khoản và quyền của Check index / Check link), đọc lần lượt bài của bạn và các trang đối thủ (mỗi bước một trang, trang báo cáo tự chạy tiếp), bỏ YouTube / Facebook / PDF.
  - Kết quả: điểm 0–100 (từ khóa chính 30, cụm từ liên quan 45, độ dài 15, số mục H2 10); từ khóa có ở title, H1, 100 từ đầu, H2/H3, meta description, URL không; số từ và số mục H2 so với trung vị đối thủ; 40 cụm từ 1–3 chữ đối thủ hay dùng (ở ≥ 30% số trang) kèm số lần trong bài của bạn; câu hỏi đối thủ đang trả lời (H2 / H3 dạng câu hỏi); dàn ý 3 trang đầu; vị trí hiện tại của bài trong top 10.
  - Không nhập URL: chỉ ra gợi ý để viết bài mới. Lịch sử các lần phân tích.
  - Trang chi tiết URL có nút "Tối ưu theo top 10 Google" điền sẵn URL và từ khóa chính (từ Search Console).
- APP_SCHEMA 22: bảng co_runs.

## v0.21.0 (11/12/2026)

- **Google Analytics 4** cho từng website (ô GA4 ở Tổng quan): dùng chung tài khoản Google đã kết nối, thêm quyền đọc Analytics (nút "Cho phép đọc Google Analytics", giữ các quyền cũ); chọn property GA4 của website.
  - Mỗi ngày lấy theo trang đích, 28 ngày và 28 ngày trước: phiên, phiên tương tác, sự kiện chính (chuyển đổi), doanh thu; tách riêng kênh Organic Search. Một lần gọi runReport cho cả website.
  - Hai nhóm mới ở Cơ hội từ Google: **Có traffic nhưng không chuyển đổi** (từ 100 phiên tự nhiên, 0 sự kiện chính, ước tính chuyển đổi bị bỏ lỡ) và **Trang ra chuyển đổi chưa lên top 3** (tỷ lệ chuyển đổi ≥ trung bình website, vị trí 4–20). Xuất CSV được.
  - Tab Việc nên làm: mỗi chuyển đổi tự nhiên tính như 5 lượt nhấp khi xếp ưu tiên; hiện số chuyển đổi dưới lượt nhấp. Trang chi tiết URL có chip GA4.
  - Cần bật Google Analytics Admin API và Google Analytics Data API, thêm quyền analytics.readonly (hướng dẫn ở Cài đặt).
- APP_SCHEMA 21: bảng ga_pages; cột sites.ga_account_id, ga_property, ga_name, ga_at, ga_error.

## v0.20.0 (11/12/2026)

- **Tốc độ / Core Web Vitals** (tab Trang → Tốc độ): đo bằng PageSpeed Insights API (Google đo trên máy chủ của Google, VPS chỉ chờ kết quả) các trang nhiều lượt nhấp nhất của mỗi website, bản điện thoại.
  - Mặc định 30 trang, 7 ngày một lần (đổi ở Cài đặt); việc nền mới "psi", mỗi trang 10–40 giây; nút "Đo lại ngay".
  - Hiện số liệu người dùng thật Chrome (CrUX: LCP, INP, CLS của chính URL, tô màu theo ngưỡng Google), điểm và LCP / TBT đo thử (Lighthouse), 3 mục nên sửa tiết kiệm nhiều thời gian nhất, link xem đủ trên PageSpeed.
  - Mục audit mới: `cwv_poor` (Trung bình), `cwv_needs` (Thấp), `lab_slow` (Thấp, khi chưa có số liệu người dùng thật). Ô tóm tắt ở Tổng quan, chip tốc độ ở trang chi tiết URL.
  - Cần API key PageSpeed Insights (miễn phí, 25.000 lượt / ngày) dán ở Cài đặt, lưu mã hóa. Chưa có key thì không đo.
- **Sơ đồ cấu trúc** (tab Trang → Sơ đồ cấu trúc): số trang theo số lần bấm từ trang chủ, cây thư mục 3 cấp (số trang, lượt nhấp, sức mạnh link nội bộ trung bình), đồ thị link nội bộ tối đa 300 trang (vẽ trên trình duyệt, kéo / phóng to, bấm để mở trang).
- APP_SCHEMA 20: bảng psi, cột sites.psi_at.

## v0.19.0 (11/12/2026)

- **So sánh lần quét** (mở rộng trang chi tiết lần quét): chọn lần quét bất kỳ để so (mặc định lần ngay trước); thêm danh sách trang mới xuất hiện / không còn, title và meta description đã đổi (kèm trước / sau). Tab Việc nên làm gắn nhãn **mới** cho lỗi mới phát sinh so với lần quét trước.
- **Nội dung gần giống** (`near_dup`, Thấp): simhash 64 bit nội dung chính (cột urls.simhash), báo khi hai trang index được lệch ≤ 3 bit (khoảng trên 90% giống), không tính trang đã trùng hoàn toàn. So theo đoạn 16 bit nên nhanh với vài nghìn trang.
- **hreflang:** thiếu thẻ đáp lại (`hreflang_no_return`) và trỏ tới trang lỗi / chuyển hướng / noindex (`hreflang_bad_target`), lưu hreflang từng trang ở bảng url_hreflang.
- **Sức mạnh link nội bộ** 0–100 (kiểu PageRank, thang log; cột urls.link_score): cột "Sức mạnh link" sắp xếp được ở tab Trang, hiện ở trang chi tiết URL kèm số lần bấm từ trang chủ.
- **Kiểm tra schema JSON-LD** theo trường bắt buộc của kết quả nhiều định dạng (app/Schema.php): `schema_json_error` (JSON sai cú pháp), `schema_missing` (Product, Offer, AggregateRating, Review, BreadcrumbList, FAQPage, Event, Recipe, VideoObject, JobPosting, LocalBusiness…), `schema_recommended` (Article / BlogPosting thiếu headline, image, datePublished, author). Đọc cả @graph và giá trị lồng nhau.
- APP_SCHEMA 19.

## v0.18.0 (11/12/2026)

- **Kiểm tra link ra ngoài** của website đang audit.
  - Gom link ra ngoài trong lúc quét (tối đa 100 link mỗi trang, kèm chữ link và rel), rồi kiểm tra ở bước nền mới "extlinks" sau khi quét xong; lần quét chỉ chốt (báo cáo, lịch sử) khi kiểm tra xong.
  - Kết quả: Tên miền đã chết (không còn NS, hỏi lại lần hai), Link hỏng (404 / 410 hoặc máy chủ con không còn địa chỉ), Lỗi tạm thời (5xx, hết giờ), Chặn công cụ (401 / 403 / 429), Hoạt động, Không kiểm tra (mạng xã hội, website lớn, vượt giới hạn).
  - Hai mục audit mới (nhóm "Link ra ngoài"): `ext_dead_domain` (Trung bình) và `ext_broken` (Thấp), báo ở trang chứa link; tự vào tab Việc nên làm.
  - Trang **Link ra ngoài** (từ dòng tóm tắt ở Audit kỹ thuật): lọc theo kết quả, xem trang nào trỏ tới với chữ link gì; nút **Kiểm tra ở Check tên miền hết hạn** tạo lô Check tên miền với các tên miền đã chết.
  - Nhẹ cho VPS: mỗi URL hỏi một lần mỗi lần quét, chỉ đọc vài KB đầu rồi ngắt; tối đa 500 URL mỗi lần quét (`ext_check_max`), cách 1,2 giây với cùng máy chủ, thời gian chờ 10 giây (`ext_timeout`). Tắt hẳn bằng `'ext_check' => false` trong config.
- APP_SCHEMA 18: bảng ext_links, ext_refs.

## v0.17.1 (11/12/2026)

- Tab mới **Việc nên làm** (và bảng 8 trang đầu ở Tổng quan): gộp lỗi kỹ thuật chưa xử lý và cơ hội từ Search Console theo từng trang, xếp theo mức ảnh hưởng tới traffic.
  - Thứ tự = (lượt nhấp 28 ngày + lượt hiển thị / 100) × mức lỗi nặng nhất của trang + lượt nhấp có thể lấy lại / có thêm (tụt traffic, CTR thấp, từ khóa sắp lên trang 1). Lỗi theo tài liệu Google tính nặng hơn lỗi theo thực hành ngành cùng mức.
  - Mỗi trang hiện các việc dạng chip (xanh: cơ hội; đỏ / cam / xám: lỗi Cao / TB / Thấp; viền nét đứt: thực hành ngành), bấm để xem cách xử lý. Lọc "Trang có traffic", chia trang 100 dòng.
  - Website chưa nối Search Console: xếp theo mức lỗi.
- Trang danh sách URL của một lỗi: thêm cột Nhấp 28 ngày, Hiển thị; xếp sẵn trang nhiều lượt nhấp lên đầu.
- Tổng quan: điểm audit ghi rõ "tham khảo"; ô lỗi kỹ thuật đổi tên thành "Lỗi kỹ thuật theo loại".

## v0.17.0 (11/12/2026)

Audit kỹ thuật thêm **31 mục kiểm tra** (từ 24 lên 55 mục), dùng lại bộ quét hiện có; xem đủ quy tắc, nguồn và cách sửa ở trang Tiêu chí.

- **Khả năng index:** nofollow trong meta robots / X-Robots-Tag; nosnippet / max-snippet:0; không khai báo canonical; canonical trỏ tới trang lỗi, chuyển hướng, noindex hoặc bị chặn; nhiều canonical khác nhau (đọc cả header HTTP Link); chuỗi chuyển hướng từ 2 bước; chuyển hướng tạm thời 302/303/307.
- **Link nội bộ:** link tới trang lỗi (báo ở trang chứa link, kèm địa chỉ hỏng); link tới URL bị chuyển hướng; trang nằm sâu từ 4 lần bấm từ trang chủ (lưu số lần bấm vào urls.click_depth); chữ link chung chung ("xem thêm", "tại đây", "read more"…) hoặc link không có chữ; link nội bộ gắn nofollow.
- **Title / meta:** description ngắn dưới 70 ký tự; nhiều thẻ title; nhiều meta description.
- **Nội dung:** H1 trùng giữa các trang; bài từ 500 từ không có H2; tiêu đề nhảy cấp (H2 → H4); nội dung chính trùng hoàn toàn (urls.body_hash).
- **Địa chỉ URL (nhóm mới):** chữ hoa, gạch dưới, tham số, dài hơn 115 ký tự, ký tự chưa mã hóa.
- **hreflang:** mã ngôn ngữ / vùng không hợp lệ (vd. en-UK, mã vùng đứng một mình).
- **Tốc độ và ảnh:** ảnh thiếu width/height (gây CLS); ảnh nặng hơn 200 KB. Dung lượng ảnh đọc từ header Content-Length (chỉ tải vài KB đầu rồi ngắt), tối đa 300 ảnh mỗi lần quét và 8 ảnh mới mỗi trang (`img_check_max` trong config để đổi).
- **Bảo mật (nhóm mới):** trang chạy http; trang https tải tài nguyên http (mixed content); form gửi qua http; trang chủ thiếu header Strict-Transport-Security, X-Content-Type-Options, X-Frame-Options.
- Sửa: đường dẫn có dấu tiếng Việt được gửi đi ở dạng mã hóa phần trăm như trình duyệt; so sánh URL (canonical, trang chủ…) coi /bài-viết/ và /b%C3%A0i-vi%E1%BA%BFt/ là một.
- APP_SCHEMA 17: bảng img_sizes, cột urls.click_depth, urls.body_hash.

## v0.16.2 (11/12/2026)

- Quét tên miền từ website: nhận biết **website chặn công cụ** thay vì báo nhầm "website có thể đã chết".
  - Trang chủ bị Cloudflare chặn (`cf-mitigated: challenge`, hoặc 403/429/503 từ máy chủ Cloudflare, vd. coingecko.com): báo "Website chặn công cụ bằng Cloudflare", bỏ các trang website còn trong hàng (sitemap…) để không hỏi tiếp, lô xong ngay. Chế độ "Cả hai" vẫn đọc tiếp bản lưu Wayback.
  - Trang chủ trả 401/403/429 không qua Cloudflare: báo "Website từ chối công cụ".
- Nút **Quét lại bằng Wayback** ngay trong lô quét website bị chặn hoặc không đọc được trang nào: chọn số bản lưu tối đa, chuyển lô sang quét bản lưu archive.org, chạy nền; tên miền đã tìm thấy giữ nguyên. Lô bị Cloudflare chặn không hiện ô "Quét tiếp" nữa.

## v0.16.1 (11/12/2026)

- Website & audit: **mọi cột đều sắp xếp được** (bấm tiêu đề cột, bấm lại để đảo chiều; ô trống luôn ở cuối).
  - Tab **Trang** và tab **Từ khóa** (đang có trên Google) sắp xếp phía máy chủ nên đúng trên toàn bộ danh sách, không chỉ trang đang xem: Trang, Index, Nhấp, Thay đổi, Hiển thị, CTR, Vị trí, Từ khóa chính, Link tới, Lỗi; tab Từ khóa thêm cột CTR, ô tìm từ khóa / URL và chia trang 100 dòng.
  - Các bảng còn lại sắp xếp ngay trên trình duyệt, tự nhận cột số / ngày / chữ: mọi bảng ở Cơ hội từ Google (gồm bảng theo lý do chưa index, canonical, ăn thịt từ khóa), quốc gia / thiết bị, từ khóa của trang, danh sách URL của một lỗi kỹ thuật, Lịch sử quét, Nạp index, Kế hoạch từ khóa.
  - Danh sách website: ô **Xếp theo** (tên miền, lượt nhấp 28 ngày, điểm audit thấp / cao, lỗi mức cao, số URL, quét gần đây) và thêm cột lượt nhấp 28 ngày.

## v0.16.0 (11/12/2026)

Audit website dùng số liệu thật của Search Console (website đã kết nối Search Console):

- **Tổng quan** mới: lượt nhấp, hiển thị, CTR, vị trí trung bình 28 ngày so với 28 ngày trước; biểu đồ 16 tháng theo tuần; ô **Cơ hội từ Google** (số mục và lượt nhấp có thể thêm của từng nhóm); quốc gia, thiết bị; lỗi kỹ thuật, điểm audit, khả năng index gom lại một chỗ.
- Tab mới **Cơ hội từ Google** với 13 nhóm phân tích, mỗi nhóm có giải thích, cách xử lý, bảng sắp xếp được và Xuất CSV:
  trang đang tụt traffic (28 ngày và 90 ngày), CTR thấp so với vị trí, từ khóa sắp lên trang 1 (vị trí 8–20), từ khóa chưa có trong nội dung / title / H1 (so không phân biệt dấu), trang không có lượt hiển thị 90 ngày, ăn thịt từ khóa, trang tiềm năng thiếu link nội bộ (kèm gợi ý bài đặt link), Google chưa index (gom theo lý do) và canonical Google chọn khác, lỗi dữ liệu có cấu trúc (theo URL Inspection), chênh lệch mobile / desktop, Discover / News / tìm kiếm hình ảnh, bài mới bao lâu có traffic, trước / sau khi sửa bài.
- Tab **Trang** (trước là Index): thêm lượt nhấp, thay đổi, hiển thị, CTR, vị trí, từ khóa chính, số lỗi của từng trang; sắp xếp theo cột; lọc thêm Có lượt nhấp, Đang tụt, 0 hiển thị.
- **Chi tiết URL** mới: số liệu 28 ngày, biểu đồ 180 ngày theo ngày có đánh dấu ngày sửa bài, danh sách việc nên làm cho trang (gộp mọi nhóm phân tích + lỗi kỹ thuật), từ khóa của trang kèm ghi chú (sắp lên trang 1, thiếu trong nội dung, chia với trang khác), quốc gia, thiết bị, trang đang trỏ link tới và gợi ý đặt thêm link, lịch sử sửa bài trước / sau, dữ liệu có cấu trúc Google đọc được.
- Số liệu lấy bằng Search Analytics API mỗi ngày một lần ở nền (việc `gscdata`), giữ 16 tháng theo ngày cho cả website, 180 ngày theo ngày cho từng trang, tối đa 50.000 cặp từ khóa × trang.
- Khi quét website, tool lưu thêm nội dung chính (bỏ dấu, tối đa 20.000 ký tự), link nội bộ giữa các trang, và ghi lại title / H1 / mô tả / nội dung đổi so với lần quét trước. Schema 15.

## v0.15.1 (11/12/2026)

- Bỏ công cụ **Ước tính traffic** (v0.15.0): dữ liệu miễn phí chỉ cho bậc, không có số traffic cụ thể nên không dùng được cho việc đánh giá website. Gỡ trang `/traffic`, `/settings/traffic`, mục trong menu và phần cron.
- Lần chạy cron đầu tiên sau khi cập nhật tự dọn: xóa bảng `tr_lookups`, `tr_cf`, token Cloudflare đã lưu và thư mục `storage/traffic/`.

## v0.15.0 (11/12/2026)

- Công cụ mới **Ước tính traffic** (`/traffic`, nhóm Website & audit): dán tối đa 10.000 website, xem **mức traffic toàn cầu** theo bậc Chrome UX Report (Top 1K, 5K, 10K… 1M; dữ liệu thật của người dùng Chrome, Google công bố hằng tháng), **xu hướng** so với 3 và 12 tháng trước, **thứ hạng Tranco**, điểm CC. Lọc đuôi, sắp xếp cột, xuất Excel / CSV; mỗi lần tra lưu thành lô (tra lại đúng danh sách cùng tháng dữ liệu thì mở lô cũ).
- Trang từng website: biểu đồ bậc traffic từng tháng (12–72 tháng), Tranco, điểm CC và RD chất lượng, Cloudflare Radar (bậc theo DNS 1.1.1.1 và các nước truy cập nhiều, khi có token), link đối chiếu SimilarWeb / Ahrefs.
- Không đưa ra số lượt truy cập: dữ liệu miễn phí chỉ có bậc / thứ hạng thật; website ngoài top 1 triệu toàn cầu ghi rõ "Ngoài top 1 triệu".
- Cài đặt **dữ liệu traffic** (quản trị viên): tải CrUX top 1 triệu toàn cầu từ github.com/zakird/crux-top-lists (khoảng 9 MB / tháng, giữ 12 / 24 / 36 tháng hoặc từ 02/2021) và Tranco top 1 triệu; tự lấy tháng mới và cập nhật Tranco mỗi tuần; nhập token Cloudflare (mã hóa). Dữ liệu ở `storage/traffic/`, xóa được. Schema 14.

## v0.14.1 (11/12/2026)

- Domain theo dõi: thanh thao tác luôn có ô **"Chuyển sang lô"** (các lô khác + **"Lô mới…"** gõ tên ngay, ví dụ Finance) và nút **Bỏ theo dõi**; trước đây hai nút này chỉ hiện khi đã tick tên và khi có từ 2 lô trở lên.
- Mỗi tên có thêm nút **"Chuyển lô"** và **"Bỏ theo dõi"** ngay dưới tên (chuyển theo lô đang chọn ở ô "Chuyển sang lô").
- Dấu ★ Đang theo dõi ở lô Check tên miền / Check ref domain bấm được để mở lô theo dõi chứa tên đó.

## v0.14.0 (11/12/2026)

- Công cụ mới **Domain theo dõi** (`/domain-watch`, nhóm Tên miền): xếp các tên miền có chỉ số tốt vào từng **lô theo dõi** (ví dụ Sport, Finance), kèm ghi chú sửa ngay trên bảng. Tool tự tra lại RDAP / WHOIS theo lịch: tên đăng ký được mỗi 24 giờ, đã hết hạn / chờ chuộc / chờ xóa mỗi 12 giờ, sắp hết hạn mỗi ngày, còn hạn 31–60 ngày mỗi 3 ngày, còn lâu mỗi tuần.
- Mỗi lần đổi tình trạng (ví dụ Còn hạn → Hết hạn, chờ chuộc → Sắp bị xóa → Có thể đăng ký) hoặc được gia hạn: ghi lịch sử, tô nổi 7 ngày, có tab "Thay đổi 7 ngày". Trang tổng có bảng **Cần chú ý** gom tên đăng ký được, sắp bị xóa, đã hết hạn, sắp hết hạn ở mọi lô.
- Thêm vào theo dõi: nút **"＋ theo dõi"** cạnh từng tên và **"Theo dõi tên đã chọn"** ở lô Check tên miền; **"＋ theo dõi"** và **"Theo dõi tên đang hiện"** ở lô Check ref domain; hoặc dán tay. Chọn lô có sẵn hoặc tạo lô mới ngay khi thêm. Kết quả tra, chỉ số RD chất lượng / điểm CC / DR, RD Ahrefs được chép sang. Tên đang theo dõi hiện dấu ★ ở các lô check.
- Trang lô theo dõi: lọc theo tình trạng, sắp xếp cột, tra lại ngay, chuyển lô, bỏ theo dõi, xuất Excel / CSV, đổi tên / xóa lô. Schema 13.

## v0.13.2 (11/12/2026)

- Check tên miền: "Có thể đăng ký" chỉ còn dành cho đuôi .com, .net, .org, .info, .biz. Ở các đuôi khác (.pro, .xyz, .online, đuôi quốc gia…), RDAP "không tìm thấy" chưa chắc mua được: nhà quản lý đuôi có thể giữ lại hoặc bán giá cao mà RDAP / WHOIS không cho biết (như wallpapers.pro). Các tên này chuyển sang kết luận mới **"Có thể còn trống, hỏi nhà đăng ký"**: vẫn ở nhóm Đáng chú ý để mua nhưng đếm riêng. Các lô cũ tự chuyển.
- Link **"hỏi nhà đăng ký ↗"** cạnh tên có thể đăng ký / cần hỏi / giá cao cấp: mở trang tìm tên miền của Namecheap để xem tên mua được không và giá.
- Ô "Có thể đăng ký" trên đầu lô và danh sách lô chỉ đếm tên chắc chắn; số cần hỏi nhà đăng ký hoặc xác nhận tay (.vn) ghi riêng bên dưới.

## v0.13.1 (11/12/2026)

- Chuyển **Check ref domain** từ nhóm Index & backlink sang nhóm **Tên miền** (menu bên trái, trang Tất cả công cụ, đường dẫn trên đầu trang), đứng sau Check tên miền hết hạn. Đường dẫn trang không đổi.

## v0.13.0 (11/12/2026)

- Check ref domain: **lịch sử tra**. Mỗi lần tra được lưu thành một lô (đặt tên được, mặc định là tên đầu tiên và số tên còn lại) kèm kết quả, ngày tra và bản dữ liệu Common Crawl. Trang Check ref domain có bảng "Lịch sử tra" (số tên, số tên có ref domain, RD cao nhất), mở lô xem lại, lọc đuôi, sắp xếp, xuất Excel / CSV mà không tra lại; đổi tên, xóa lô.
- Dán lại đúng danh sách đã tra (cùng bản dữ liệu) thì tool mở lô cũ thay vì tra lại. Ô **"Tìm tên miền đã tra"**: gõ một tên để xem nó nằm trong các lô nào và kết quả lần trước.
- Lô tra theo bản dữ liệu cũ được đánh dấu "bản cũ", có nút **Tra lại theo bản mới**. Schema 12.
- Khôi phục web từ Wayback: bỏ qua file trong `/cdn-cgi/` (script bảo vệ email Cloudflare tự sinh, không phải của website).

## v0.12.1 (11/12/2026)

- Khôi phục web từ Wayback: thanh tiến độ tính cả ảnh, CSS, JS (trước chỉ tính trang HTML nên chạy hết thanh khi ảnh còn đang tải), hiện số mục còn lại và thời gian ước tính.
- Cron dành thêm thời gian rảnh của mỗi phút cho việc khôi phục (nhanh hơn khi không có việc khác).

## v0.12.0 (11/12/2026)

- Công cụ mới **Khôi phục web từ Wayback** (`/wayback-restore`, nhóm Tên miền): nhập tên miền → chọn một bản lưu trang chủ (mỗi tháng một bản, có link xem trên archive.org) → tool tải nền mọi trang HTML (bản lưu mới nhất không sau thời điểm chọn, trong 3 năm trước đó, tối đa 10.000 trang), ảnh, CSS, JS, font; bỏ trang rác / spam; sửa link về đường dẫn cũ.
- Kết quả: **gói HTML tĩnh (.zip)** giữ giao diện và đường dẫn cũ (kèm `nginx.conf` cho aaPanel và hướng dẫn), **file nhập WordPress (.xml)** gồm bài viết / trang (tiêu đề, nội dung chính, ngày đăng, chuyên mục, slug cũ). Có nút Dừng và đóng gói, Đóng gói lại, Xóa (xóa cả file). Schema 11.

## v0.11.1 (11/12/2026)

- Trang lô check tên miền (cả lô quét domain từ website): **bấm tiêu đề cột để sắp xếp**: tên miền, kết quả, ngày đăng ký, ngày hết hạn / còn lại, lịch sử Wayback, nhà đăng ký; bấm lại để đảo chiều. Ô "Xếp theo" có thêm các cách này; lọc kết quả, lọc đuôi và số tên mỗi trang giữ nguyên.
- Check ref domain: **bấm tiêu đề cột để sắp xếp** (tên miền, RD chất lượng, điểm CC, hạng) và **lọc theo đuôi** (.com, .net, .io…, kèm số tên); Xuất Excel / CSV theo đúng các tên đang hiện và thứ tự đang xếp. Trang danh sách ref domain cũng sắp xếp được.

## v0.11.0 (10/12/2026)

- **Nhận đúng tên miền theo danh sách đuôi đầy đủ** (Public Suffix List): `com.tr`, `org.tr`, `in.th`, `co.uk`… không còn bị coi là tên miền "Có thể đăng ký"; `x.y.co.kr` lấy đúng `y.co.kr`. Tên đã nhận nhầm trong các lô cũ tự chuyển sang "Không hợp lệ".
- Kết luận mới **"Có thể bị giữ / giá cao cấp"**: tên chưa ai đăng ký nhưng chỉ 1–2 ký tự, hoặc 3–4 ký tự / là từ tiếng Anh phổ thông trên đuôi mới (.xyz, .one, .fun, .tech…) và đuôi hay bán giá cao (.io, .ai, .co…).
- Trước khi kết luận "Có thể đăng ký", tool **hỏi thêm DNS**: tên còn máy chủ tên miền thì chuyển sang "Đã đăng ký" kèm ghi chú cần xác nhận tay. Các tên "Có thể đăng ký" trong lô cũ được check lại tự động.
- **Nhập chỉ số Ahrefs** vào lô từ file Batch Analysis (.xlsx hoặc CSV): gắn DR, ref domain, backlink cho từng tên, xếp theo "DR Ahrefs cao nhất" / "RD Ahrefs nhiều nhất", thêm 3 cột khi xuất file.
- Số từ Common Crawl đổi tên thành **"RD chất lượng (ước tính)"** và ghi rõ vì sao thấp hơn Ahrefs. Schema 10.

## v0.10.2 (10/12/2026)

- Sửa lỗi trang Check ref domain báo "Allowed memory size … exhausted": trước đây mỗi lần tra giữ tới 48 ô dữ liệu đã giải nén (khoảng 3 MB mỗi ô) trong bộ nhớ, vượt giới hạn 128 MB của PHP.
- Dữ liệu ref domain chuyển sang dạng nhị phân tra nhanh (file 16 byte / tên, tìm kiếm nhị phân, không phải giải nén): tra 10.000 tên chỉ cần vài MB bộ nhớ và dưới 1 giây. Dữ liệu đã tải không phải tải lại: cron tự đổi sang dạng mới trong vài phút sau khi cập nhật.

## v0.10.1 (10/12/2026)

- Trang lô check tên miền có ô **Hiển thị** 50 / 100 / 200 / 500 / 1.000 tên mỗi trang (mặc định 200), tool nhớ lựa chọn cho các lần sau; tick chọn và xuất tên đã chọn áp dụng cho cả trang đang xem.

## v0.10.0 (10/12/2026)

- Công cụ mới **Check ref domain** (`/refdomains`, nhóm Index & backlink): số tên miền trỏ link về và **điểm CC** (0–100) của tối đa 10.000 tên miền mỗi lần, xuất Excel / CSV. Tính từ dữ liệu mở **Common Crawl** (web graph mức tên miền), server tự tải và tự tính, không qua API hay công cụ bên thứ ba.
- **Cài đặt dữ liệu ref domain** (`/settings/refdomains`, quản trị viên): tìm bản phát hành mới, tải và xử lý chạy nền trong cron (khoảng 1–2 giờ, dừng / chạy tiếp được), xem dung lượng, **xóa toàn bộ dữ liệu** một nút. Mặc định không giữ file liên kết 13,6 GB (còn khoảng 2–3 GB); tick "Giữ file liên kết" để lấy được **danh sách ref domain** của từng tên.
- Lô Check tên miền: mỗi tên hiện số ref domain và điểm CC, xếp theo "Ref domain nhiều nhất" / "Điểm CC cao nhất", file xuất có thêm 2 cột. Schema 9.

## v0.9.2 (10/12/2026)

- Trang lô check tên miền: tick tên rồi bấm **Xuất Excel tên đã chọn** hoặc **CSV** để tải file chỉ gồm các tên đó.
- Khi đang lọc (theo kết quả hoặc đuôi), có nút **Xuất N tên đang xem**: tải mọi tên theo bộ lọc, gồm cả các trang sau. Nút Xuất Excel / CSV ở đầu trang vẫn xuất cả lô.

## v0.9.1 (10/12/2026)

- Ba cách tạo lô check tên miền (Dán danh sách, Quét domain từ website, Nhập file backlink) thành nút có biểu tượng và màu riêng (xanh dương, xanh ngọc, tím); tab lọc kết quả có số đếm tô màu theo nhóm.
- Lô check tên miền có bộ lọc **Đuôi** (.com, .net, .io, .com.vn…) kèm số tên mỗi đuôi; dùng chung với tab lọc kết quả và cách xếp, "Check lại N tên đang xem" theo đúng bộ lọc.
- Ô lọc đường dẫn khi quét website chỉ ghi ví dụ chung `/url`.

## v0.9.0 (10/12/2026)

- Quét domain từ website **đọc sitemap.xml trước** (cả sitemap ở tên miền con và file .xml.gz), lấy ngay toàn bộ trang website khai báo.
- Ô **Chỉ quét đường dẫn chứa** / **Bỏ qua đường dẫn chứa** (vd. `/currencies/, /exchanges/`) và tùy chọn **Bỏ qua bản dịch** (`/vi/`, `/ja/`…).
- Trần một lô quét website tăng lên **30.000 trang**; nút **Quét tiếp** cho lô đã xong / đã dừng (không đọc lại trang cũ, giữ tên miền đã có).
- Báo rõ khi lô đủ 10.000 tên miền; cron dành thêm thời gian rảnh cho quét website (nhanh khoảng gấp đôi). Schema 8.

## v0.8.3 (09/12/2026)

- Danh sách lô **Tên miền**: nút **Xóa** trên từng lô và **Xóa lô đã chọn** cho nhiều lô (có hộp xác nhận).
- Tăng giới hạn một lô Check tên miền lên **10.000 tên miền** (dán danh sách, quét website, nhập file backlink; trước là 1.000 / 5.000).

## v0.8.2 (09/12/2026)

- Chân trang mọi trang hiện **phiên bản đang chạy**, kèm link **Nhật ký phiên bản** (`/changelog`, đọc từ CHANGELOG.md).
- Gói cập nhật có sẵn `CHANGELOG.md` và `.gitignore` để ghi lịch sử lên GitHub.

## v0.8.1 (09/12/2026)

- Tìm email không bỏ sót trang có tiền tố hoặc không có tiền tố (`/lien-he-…`, `/gioi-thieu-…`, `/about-…`, `/contact-…`): khớp theo đầu slug không dấu, 3 tầng chữ khóa, link footer, sitemap, đi tiếp cấp 2, trang dự phòng không có chữ khóa.
- Lưu và xuất danh sách các trang đã đọc. Schema 7.

## v0.8.0 (09/12/2026)

- Search Console: nút **Ngắt kết nối** tài khoản Google (thu hồi quyền) và nút **Gỡ** từng website.
- Thêm **Tìm email website** (nhóm menu Khách hàng): email, điện thoại, Facebook/Zalo công khai ở footer và trang liên hệ / giới thiệu. Schema 6.

## v0.7.0 (09/12/2026)

- Thêm **Quét domain từ website** (website đang chạy và/hoặc bản lưu Wayback Machine) và **Nhập file backlink** (Ahrefs, Semrush, Majestic, Search Console).
- Số link trỏ tới mỗi tên miền; lịch sử Wayback (năm có bản lưu, tiêu đề cũ, dấu hiệu spam); xếp theo số link / tuổi; nút Dừng quét.
- Lệnh cập nhật bỏ qua `public/.user.ini`. Schema 5.

## v0.6.2 (09/12/2026)

- Sửa báo nhầm "giới hạn số lần hỏi" do chữ trong điều khoản WHOIS (gặp ở .io).
- Khi RDAP/WHOIS lỗi thì hỏi thêm DNS; hết lượt thử thì kết luận theo DNS.

## v0.6.1 (09/12/2026)

- Số ngày còn lại tính theo ngày lịch Việt Nam (hết lệch 1 ngày).
- Ẩn các khóa thông thường của nhà đăng ký (client/server … prohibited) trên bảng.

## v0.6.0 (09/12/2026)

- Thêm **Check tên miền hết hạn** (miễn phí): RDAP → WHOIS cổng 43 → DNS.
- Kết luận: có thể đăng ký, sắp bị xóa, chờ chuộc, đã hết hạn, sắp hết hạn, còn hạn; ngày đăng ký, ngày hết hạn, nhà đăng ký, NS.
- Tự thử lại khi máy chủ giới hạn; xuất Excel/CSV. Nhóm menu Tên miền. Schema 4.

## v0.5.0 (09/12/2026)

- Giao diện mới để thương mại hoá: menu nhóm theo danh mục công cụ, thanh trên (tìm kiếm Ctrl K, Tạo mới, VI/EN, tài khoản).
- Trang Tổng quan, Tất cả công cụ + "Báo tôi khi có", Tìm kiếm không dấu, Báo cáo gửi khách, menu điện thoại.
- Danh sách website chuyển sang `/sites`.

## v0.4.0 (09/12/2026)

- Thêm **Check index** và **Check link** (chuyển từ CRM quantri.backlinkaz.com 1.74, chạy độc lập).
- Cài đặt Serper (API key mã hoá), báo cáo khách cho lô link (`/lr/{mã}`).
- Cron chạy thêm hàng đợi check link. Schema 3.

## v0.3.3 (trước 09/12/2026)

- Bảng URL hiện cả tham số sau dấu `?`.
- Bản nền: audit onpage, quét website, Search Console (chỉ đọc), nạp index, kế hoạch từ khóa, báo cáo gửi khách.

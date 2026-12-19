# BacklinkAZ SEO Tool v0.8.3

Ứng dụng web kiểm tra index, audit website và quản lý từ khóa cho nhiều website, dùng cho nội bộ và khách của BacklinkAZ. Tên miền dự kiến: `tool.backlinkaz.com`.

PHP 8.1 trở lên, MySQL (hoặc SQLite để chạy thử). Không dùng framework, không cần Composer. Cần các extension: `pdo_mysql`, `curl`, `dom`, `mbstring`, và `sodium` hoặc `openssl` (để mã hoá khoá Google).

## Các module

| Module | Làm gì | Trạng thái v0.8.3 |
|---|---|---|
| Dự án SEO | Mỗi dự án gắn một website: việc cần làm (bộ việc mẫu, việc lặp lại hằng ngày / tuần / tháng), danh sách content theo trạng thái kèm lượt nhấp và index của từng bài, từ khóa theo dõi thứ hạng hằng ngày từ Search Console (miễn phí, lịch sử 180 ngày, gợi ý từ khóa), tổng quan lượt nhấp, hiển thị, vị trí. Từ v0.30.0. Từ v0.31.0: giai đoạn & KPI (đầu kỳ, cuối kỳ, mục tiêu), chi phí theo hạng mục và giai đoạn, backlink đã đặt (gửi sang Check link & index), tài sản dự án, kho site đặt link dùng chung, báo cáo gửi khách theo giai đoạn | Chạy được với Search Console giả lập; chưa gọi Search Console thật |
| Tài khoản | Đăng ký, đăng nhập bằng email và mật khẩu. Mỗi người chỉ thấy website của mình. Người đăng ký đầu tiên là quản trị | Chạy được |
| Sites | Thêm website theo tên miền, giới hạn số site và số URL theo cấu hình | Chạy được |
| Index | Đọc robots.txt và sitemap, thu thập từng trang, kết luận trang có đủ điều kiện index không và vì sao (robots, noindex, canonical, lỗi HTTP, chuyển hướng) | Chạy được |
| Audit | 24 mục kiểm tra, mỗi mục ghi rõ nguồn quy tắc (tài liệu Google hay thực hành ngành), mức độ và cách xử lý; điểm audit cho mỗi site; trang chi tiết từng URL | Chạy được |
| Trạng thái xử lý | Mỗi nhóm lỗi hoặc từng URL đặt được Đang xử lý, Đã xử lý, Không xử lý kèm ghi chú. Lỗi Không xử lý phải có lý do, không tính vào điểm và hiện riêng trong báo cáo. Lỗi Đã xử lý được xác nhận ở lần quét sau | Chạy được |
| Lịch sử quét | Mỗi lần quét toàn bộ được lưu: số liệu, chi tiết từng URL (30 lần gần nhất), so sánh với lần trước (lỗi đã hết, lỗi mới). Xuất Excel 5 sheet, in ra PDF, link báo cáo riêng cho từng lần quét | Chạy được |
| Nạp index | Danh sách URL Google chưa index kèm lý do Google đưa ra, gửi lại sitemap qua Search Console API, mở sẵn URL Inspection cho từng URL, đánh dấu đã yêu cầu và tự hỏi lại Google mỗi ngày | Màn hình và thao tác đã chạy thử; **các lệnh gọi tới Google chưa chạy thử** trên máy thử nghiệm (không có mạng tới Google) |
| Tiêu chí audit | Trang `/criteria` trong menu, xem được cả khi chưa đăng nhập: với từng mục ghi điều kiện công cụ báo lỗi, nguồn nói gì kèm link tài liệu gốc, cách xử lý, điều công cụ chưa thấy được, cách tính điểm | Chạy được |
| Từ khóa | Nhập file xuất từ Google Ads Keyword Planner, đối chiếu từng từ khóa với title và H1 để tìm từ khóa chưa có trang | Chạy được |
| Search Console | Màn hình riêng trong menu, ba bước: bật kết nối cho hệ thống, kết nối tài khoản Google, chọn property cho từng website. Chỉ đọc: trạng thái index thật của từng URL (2.000 URL/ngày/site), số liệu Search Analytics 16 tháng cho phần audit (tab Cơ hội từ Google: 13 nhóm phân tích theo trang và từ khóa) | Màn hình và luồng chuyển sang Google đã chạy thử; **phần nhận dữ liệu từ Google chưa chạy thử** vì chưa có khoá |
| Cài đặt | Chỉ quản trị viên: nhập Client ID và Client secret của Google ngay trên giao diện (secret được mã hoá, không hiển thị lại), bật tắt việc tự đăng ký | Chạy được |
| Check link & index | Dán danh sách link (backlink Entity, Textlink báo, Báo PR… hoặc link bất kỳ). Công cụ mở từng link để lấy mã trạng thái thật (200, 301, 404, 503…), chuỗi chuyển hướng, thẻ noindex, link trỏ về website khách; rồi hỏi Google từng link qua Serper.dev bằng `site:`. Ba kiểu check: index link còn sống (mặc định, bỏ link chết và link chuyển hướng), index mọi link, hoặc chỉ check tình trạng (không tốn credit). Lọc theo nhóm mã và theo kết quả, sửa tay, tự check lại theo lịch, link báo cáo gửi khách, xuất Excel / CSV. Từ v0.29.0 là một mục; trước đó là hai mục Check index và Check link. |
| Cài đặt Serper | Quản trị viên: nhiều API key Serper, tự chuyển key khi hết credit, quốc gia / ngôn ngữ tìm kiếm, mốc check lại, ai được dùng | Chạy được |
| Check tên miền hết hạn | Dán tối đa 10.000 tên miền (hoặc URL), tra miễn phí: RDAP của nhà quản lý đuôi → WHOIS cổng 43 → DNS. Cho biết tên nào có thể đăng ký, sắp bị xóa, chờ chuộc, đã hết hạn, sắp hết hạn (≤ 30 ngày); ngày đăng ký, ngày hết hạn, số ngày còn lại, nhà đăng ký, NS. Tự thử lại khi máy chủ giới hạn; check lại, xóa, thêm tên; xuất Excel/CSV. Đuôi .vn chỉ biết đã đăng ký hay có thể còn trống (VNNIC không công bố dữ liệu miễn phí) | Chạy được (thử với RDAP, WHOIS, DNS giả lập) |
| Domain theo dõi | Xếp tên miền vào từng lô theo dõi (Sport, Finance…) kèm ghi chú, thêm từ lô Check tên miền / Check ref domain; tự tra lại theo lịch, ghi lịch sử khi hết hạn, chờ chuộc, chờ xóa, đăng ký được hoặc gia hạn | Chạy được (thử với RDAP giả lập) |
| Khôi phục web từ Wayback | Tải lại website cũ của tên miền tại một bản lưu: gói HTML tĩnh (.zip) giữ giao diện và đường dẫn, file nhập WordPress (.xml) | Chạy được (thử với Wayback giả lập) |
| Check ref domain | Số tên miền trỏ link về và điểm CC của bất kỳ tên miền nào, từ dữ liệu mở Common Crawl tải về server (miễn phí, không qua API bên thứ ba); danh sách ref domain khi giữ file liên kết; lịch sử các lô đã tra | Chạy được (thử với dữ liệu giả lập) |
| Quét domain từ website / Nhập file backlink | Quét một website (đọc sitemap.xml rồi đi theo link nội bộ, theo robots.txt, lọc đường dẫn, bỏ bản dịch, tối đa 30.000 trang, quét tiếp được) hoặc bản lưu Wayback Machine của nó (website đã chết, tối đa 1.000 trang), gom mọi tên miền nó trỏ link ra; hoặc đọc file backlink CSV/TSV của Ahrefs, Semrush, Majestic, Search Console. Tên tìm thấy vào lô Check tên miền, có số link, trang thấy link. Tên mua được tự lấy lịch sử Wayback: năm có bản lưu, tiêu đề cũ, dấu hiệu spam | Chạy được (thử với website và Wayback giả lập) |
| Tìm email website | Nhập danh sách website (tối đa 1.000), mở trang chủ (cả footer) và tối đa 4 trang liên hệ / giới thiệu, lấy email, số điện thoại, Facebook / Zalo công khai; nhận email bị Cloudflare che, dạng [at]; theo robots.txt. Chép toàn bộ email, xuất Excel (2 trang: theo website, theo email) | Chạy được (thử với website giả lập) |
| Quét Google Maps | Gom địa điểm của một từ khóa trong một tỉnh, thành phố hoặc quốc gia: tên, danh mục, điện thoại, website, số sao, số đánh giá, địa chỉ; ranh giới từ OpenStreetMap; lưới ô tự chia nhỏ ở khu đông địa điểm; gửi website sang Tìm email website; xuất Excel / CSV. Miễn phí, không cần API. Dừng hẳn khi Google báo giới hạn | Chạy được với máy giả lập và hai câu trả lời thật của Google Maps; chưa quét thật một khu vực từ VPS |
| Report | Link báo cáo chỉ xem cho khách, không cần đăng nhập, in ra PDF được; thu hồi bằng cách tạo link mới | Chạy được |

Chưa có trong bản này: PageSpeed và Core Web Vitals, chấm điểm nội dung theo từ khóa, so sánh giữa các lần quét, gửi báo cáo định kỳ.

## Cấu trúc

```
public/            thư mục gốc của tên miền (index.php, assets/app.css, assets/app.js)
app/bootstrap.php  cấu hình, CSDL (tự tạo bảng), phiên đăng nhập, mã hoá
app/Http.php       tải trang, chặn truy cập vào mạng nội bộ
app/Crawler.php    robots.txt, sitemap, phân tích trang
app/Checks.php     danh mục lỗi và cách chấm
app/Gsc.php        Google đăng nhập và Search Console
app/Jobs.php       hàng đợi tác vụ nền: sitemap → crawl → gsc
app/web.php        định tuyến và xử lý yêu cầu
app/Marks.php      trạng thái xử lý của từng lỗi
app/Scans.php      lịch sử quét, snapshot, so sánh hai lần quét
app/Render.php     dựng trang bằng Chrome không giao diện (render JavaScript), so HTML gốc với trang đã dựng
bin/render-check.php  kiểm tra máy chủ có dựng trang được không, dựng thử một URL
bin/maps-check.php    kiểm tra máy chủ có lấy được dữ liệu Google Maps không, và bằng cách nào (5 đến 7 yêu cầu thử)
bin/seranking-check.php  kiểm tra API key của SE Ranking và thử lấy dữ liệu 2 tên miền (khoảng 130 credit; thêm --free thì chỉ kiểm tra khóa và số dư)
app/catalog.php    danh mục công cụ (nhóm, tên, mô tả, trạng thái, biểu tượng, đường dẫn) và chữ theo ngôn ngữ t()
app/views_home.php   Tổng quan, Tất cả công cụ, Tìm kiếm, Báo cáo gửi khách
app/LinkCheck.php  Check link & index: Serper, mở thử link, hàng đợi, xuất file
app/views_links.php  giao diện Check link & index, Cài đặt Serper, báo cáo khách
app/DomainCheck.php  Check tên miền hết hạn: RDAP, WHOIS, DNS, hàng đợi, kết luận
app/views_domains.php  giao diện Check tên miền hết hạn
app/DomainHarvest.php  quét domain từ website / Wayback, nhập file backlink, lịch sử Wayback
app/RefDomains.php     ref domain + điểm CC từ web graph Common Crawl (tải, đếm, tra cứu, danh sách)
app/EmailFinder.php  tìm email, điện thoại, Facebook / Zalo trên website
app/views_emails.php  giao diện Tìm email website
app/Maps.php         Quét Google Maps: ranh giới OpenStreetMap, lưới ô, gọi và đọc dữ liệu Google Maps, hàng đợi, giãn cách
app/views_maps.php   giao diện Quét Google Maps
app/SeRanking.php    Phân tích tên miền: gọi Data API của SE Ranking (ref domain, backlink, điểm uy tín, traffic), hàng đợi, giãn cách, dùng lại kết quả 30 ngày
app/views_seranking.php  giao diện Phân tích tên miền và trang Cài đặt SE Ranking
app/Ai.php           Trợ lý AI của Dự án SEO: gọi Claude (Messages API), nhận xét giai đoạn, gợi ý việc, dàn ý bài, trần token
app/Telegram.php     cảnh báo Dự án SEO qua bot Telegram (sendMessage, getUpdates), bản tóm tắt mỗi sáng
app/Projects.php     Dự án SEO: bảng, việc lặp lại, bộ việc mẫu, lấy thứ hạng từ khóa từ Search Console
app/views_projects.php  giao diện Dự án SEO (danh sách, tổng quan, việc cần làm, content, từ khóa, thông tin dự án)
app/views_projects3.php giao diện Dự án SEO giai đoạn 3: Đối thủ
app/views_projects2.php giao diện Dự án SEO giai đoạn 2 (giai đoạn & KPI, chi phí, backlink & tài sản, kho site đặt link, báo cáo /pr/…)
app/AdsScan.php    Google ADS → Quét dự án: lưu, phân loại, dashboard, Excel 4 trang, hàng đợi quét trên máy chủ
app/ads-collector.js  bộ thu thập chạy trong trang Ads Transparency Center (nạp bằng Chrome không giao diện)
app/views_ads.php  giao diện Quét dự án
app/AdsWatch.php   Google ADS → Theo dõi tài khoản: lưu lần quét, mẫu mới / ngừng, quét hằng ngày
app/views_adswatch.php  giao diện Theo dõi tài khoản
agent/             máy quét ở nhà (Node.js) và bộ cài Windows; tải về ở Google ADS → Máy ở nhà
bin/ads-worker.php tiến trình nền quét quảng cáo (cron bật khi có lần quét chờ)
app/Xlsx.php       ghi file Excel (cần extension zip; thiếu thì xuất CSV)
app/views.php      giao diện chung
app/views_audit.php  giao diện audit, lịch sử quét, nạp index, báo cáo khách
bin/cron.php       tác vụ nền, chạy bằng cron
config.sample.php  mẫu cấu hình
storage/           file khoá của cron (và SQLite nếu dùng)
```

## Cài đặt

```bash
unzip seotool-v0.3.3.zip -d /home/tool.backlinkaz.com/
cd /home/tool.backlinkaz.com/seotool
cp config.sample.php config.php
php -r 'echo bin2hex(random_bytes(32)), "\n";'   # dán kết quả vào app_key
```

1. Tạo CSDL MySQL và điền `db_dsn`, `db_user`, `db_pass` trong `config.php`. Bảng tự được tạo ở lần chạy đầu.
2. Trỏ thư mục gốc của tên miền vào `seotool/public`. Chỉ thư mục này được phép truy cập từ web; `config.php`, `app/`, `storage/` nằm ngoài.
3. Nginx cần chuyển mọi địa chỉ không phải file về `index.php`: `try_files $uri /index.php?$query_string;`. Apache và LiteSpeed dùng file `.htaccess` có sẵn.
4. Thêm cron chạy mỗi phút:
   ```
   * * * * * php /home/tool.backlinkaz.com/seotool/bin/cron.php >/dev/null 2>&1
   ```
5. Mở trang, tạo tài khoản đầu tiên (tài khoản quản trị), thêm website.

## Kết nối Google

Làm trên giao diện, không cần sửa file:

1. Đăng nhập bằng tài khoản quản trị, vào **Cài đặt**. Trang này ghi sẵn ba bước tạo khoá trong Google Cloud Console và địa chỉ redirect cần dán (`https://tool.backlinkaz.com/google/callback`).
2. Dán Client ID và Client secret, bấm Lưu cài đặt.
3. Vào **Search Console**, bấm Kết nối tài khoản Google, rồi chọn property cho từng website.

Ứng dụng chỉ xin quyền đọc. Khi chưa có khoá, mọi chức năng khác vẫn chạy. Khoá đặt trong `config.php` (`google_client_id`, `google_client_secret`) vẫn dùng được; khoá nhập ở trang Cài đặt được ưu tiên.

Website của khách: chủ site thêm email Google của bạn làm người dùng “Restricted” trong Search Console (Settings → Users and permissions), không cần xác minh lại.

## Cập nhật từ GitHub (từ 10/12/2026)

Mã nguồn nằm ở repo `phantai-tony/backlinkaz-seo-tool`. Mỗi phiên bản là một commit có tiêu đề `vX.Y.Z: …`; Claude đẩy bản mới lên một nhánh `claude/…` và mở pull request, chủ dự án bấm **Merge pull request** (chọn **Create a merge commit**, không dùng Squash hay Rebase để giữ từng commit phiên bản).

Trên VPS 116.118.2.13 (tool chạy ở máy này từ 17/12/2026; trước đó là VPS 103.195.238.177, nên các mục "Nâng cấp lên …" từ v0.27.2 trở về trước ghi máy cũ), script `deploy/deploy-tool.sh` (chép vào `/root/deploy-tool.sh`) cài bản mới bằng một lệnh:

```bash
bash /root/deploy-tool.sh            # cài bản vX.Y.Z mới nhất
bash /root/deploy-tool.sh v0.8.2     # cài (hoặc quay lại) đúng một bản
```

Script: lần đầu tự nối thư mục site với GitHub; tự gắn tag `vX.Y.Z` cho commit phiên bản chưa có tag và đẩy tag lên GitHub (deploy key của server); dừng nếu server có file bị sửa tay; không đụng `config.php`, `storage/`, `public/.user.ini`; đổi chủ file sang `www`; ghi `/root/deploy-tool.log`.

Lấy script về lần đầu (sau khi đã merge pull request có thư mục `deploy/`):

```bash
cd /root
git -C /root/backlinkaz-seo-tool pull --quiet || git clone git@github-seotool:phantai-tony/backlinkaz-seo-tool.git /root/backlinkaz-seo-tool
cp /root/backlinkaz-seo-tool/deploy/deploy-tool.sh /root/deploy-tool.sh
chmod +x /root/deploy-tool.sh
```

## Nâng cấp lên v0.47.3

Chạy trên **VPS 116.118.2.13**, sau khi đã merge pull request của v0.47.3 (đã gồm v0.47.2):

```bash
bash /root/deploy-tool.sh
```

Sau đó Ctrl + F5 (đổi app.css). Không đổi cơ sở dữ liệu.

## Nâng cấp lên v0.47.2

Chạy trên **VPS 116.118.2.13**, sau khi đã merge pull request của v0.47.2:

```bash
bash /root/deploy-tool.sh
```

Không đổi cơ sở dữ liệu. Bộ thu thập lên 2.4.0, máy ở nhà tự nhận bản mới ở lần quét sau (không cần cài lại).

## Nâng cấp lên v0.47.1

Chạy trên **VPS 116.118.2.13**, sau khi đã merge pull request của v0.47.1:

```bash
bash /root/deploy-tool.sh
```

Sau đó Ctrl + F5 (đổi app.css). Không đổi cơ sở dữ liệu.

## Nâng cấp lên v0.47.0

Chạy trên **VPS 116.118.2.13**, sau khi đã merge pull request của v0.47.0:

```bash
bash /root/deploy-tool.sh
```

Sau đó Ctrl + F5 (đổi app.css). Không đổi cơ sở dữ liệu (tài khoản đã loại lưu ở bảng `ads_own` với kind = `hide`).

## Nâng cấp lên v0.46.0

Chạy trên **VPS 116.118.2.13**, sau khi đã merge pull request của v0.46.0:

```bash
bash /root/deploy-tool.sh
```

Sau đó Ctrl + F5 (đổi app.css). Không đổi cơ sở dữ liệu. Mục Google ADS → "Quét nhiều đối thủ" giờ tên là "Quét dự án" (đường dẫn `/ads` giữ nguyên).

## Nâng cấp lên v0.45.2

Chạy trên **VPS 116.118.2.13**, sau khi đã merge pull request của v0.45.2:

```bash
bash /root/deploy-tool.sh
```

Sau đó Ctrl + F5 (đổi app.css). Không đổi cơ sở dữ liệu.

## Nâng cấp lên v0.45.1

Chạy trên **VPS 116.118.2.13**, sau khi đã merge pull request của v0.45.1:

```bash
bash /root/deploy-tool.sh
```

Sau đó Ctrl + F5 (đổi app.css). Không đổi cơ sở dữ liệu.

## Nâng cấp lên v0.45.0

Chạy trên **VPS 116.118.2.13**, sau khi đã merge pull request của v0.45.0:

```bash
bash /root/deploy-tool.sh
```

Sau đó Ctrl + F5 (đổi app.js, app.css). Cơ sở dữ liệu tự nâng lên schema 45 (thêm bảng `ads_groups`). Trang mới: `/ads/site?d=<tên miền>` (chi tiết website), `/ads/groups` (nhóm đối thủ).

## Nâng cấp lên v0.44.0

Chạy trên **VPS 116.118.2.13**, sau khi đã merge pull request của v0.44.0:

```bash
bash /root/deploy-tool.sh
```

Sau đó Ctrl + F5 (bản này đổi app.js và app.css). Không đổi cơ sở dữ liệu.

## Nâng cấp lên v0.43.0

Chạy trên **VPS 116.118.2.13**, sau khi đã merge pull request của v0.43.0:

```bash
bash /root/deploy-tool.sh
```

Sau đó Ctrl + F5. Cơ sở dữ liệu tự nâng lên schema 44 (thêm 3 cột cho bảng `ads_jobs`). Máy ở nhà không cần cài lại: bộ thu thập mới được tool gửi xuống mỗi lần quét. Muốn hai máy chia nước thì máy ở nhà phải đang kết nối.

## Nâng cấp lên v0.40.0

Chạy trên **VPS 116.118.2.13**, sau khi đã merge pull request của v0.40.0 (đã gồm v0.38.0, v0.38.1, v0.39.0):

```bash
# VPS 116.118.2.13
bash /root/deploy-tool.sh
```

Sau đó Ctrl + F5. Cơ sở dữ liệu tự nâng lên schema 43 (thêm 4 bảng, 2 cột). Không cần thêm cron: tác vụ cron mỗi phút hiện có tự xếp lần quét theo dõi lúc 1 giờ sáng giờ Việt Nam.

Mục mới: Google ADS → **Theo dõi tài khoản** (`/ads/watch`).

## Nâng cấp lên v0.39.0

Chạy trên **VPS 116.118.2.13**, sau khi đã merge pull request của v0.39.0 (đã gồm v0.38.0 và v0.38.1):

```bash
# VPS 116.118.2.13
bash /root/deploy-tool.sh
```

Sau đó Ctrl + F5. Cơ sở dữ liệu tự nâng lên schema 42 (thêm 1 bảng, 4 cột).

Cài máy ở nhà (Windows, làm một lần):
1. Trên tool: Google ADS → Quét dự án → **Máy ở nhà** → nhập tên máy → **Tạo khóa**, sao chép khóa (chỉ hiện một lần).
2. Tải bộ cài (zip) trên cùng trang, giải nén vào thư mục cố định, ví dụ `C:\BacklinkAZ-Agent`.
3. Máy cần Node.js 22 trở lên (nodejs.org, bản LTS) và Chrome hoặc Edge. Kiểm tra: mở Command Prompt, gõ `node -v`.
4. Nhấp đúp `cai-dat.cmd`, dán khóa, Enter. Thấy "Kết nối được tool" là xong; trang Máy ở nhà sẽ ghi "Đang kết nối".

Gỡ: nhấp đúp `go-cai-dat.cmd`, rồi thu hồi khóa trên tool. Nhật ký trên máy: `%LOCALAPPDATA%\BacklinkAZ-Agent\agent.log`.

## Nâng cấp lên v0.38.0 và v0.38.1

Chạy trên **VPS 116.118.2.13**, sau khi đã merge pull request của v0.38.1 (đã gồm v0.38.0):

```bash
# VPS 116.118.2.13
bash /root/deploy-tool.sh
```

Sau đó Ctrl + F5. Cơ sở dữ liệu tự nâng lên schema 41 ở lần mở trang đầu tiên: thêm 2 bảng và 3 cột, không sửa dữ liệu cũ.

Lần quét cũ (trước v0.38.0) thiếu mẫu và quốc gia chỉ theo vài mẫu đã mở: quét lại các sàn cần số liệu chính xác. Từ v0.38.1 mỗi tên miền mất khoảng 3–4 phút (sàn nhiều quảng cáo 5–8 phút); trong lúc quét, Chrome trên VPS chiếm khoảng 300–500 MB RAM.

## Nâng cấp lên v0.37.1

Chạy trên **VPS 116.118.2.13**, sau khi đã merge pull request của v0.37.1:

```bash
# VPS 116.118.2.13
bash /root/deploy-tool.sh
```

Sau đó Ctrl + F5. Cơ sở dữ liệu tự nâng lên schema 40 ở lần mở trang đầu tiên: xóa bảng `api_keys` (khóa của extension), không đụng bảng nào khác. Các lần quét cũ, kể cả lần quét bằng extension, giữ nguyên.

Bản này gỡ hẳn extension Chrome: quét quảng cáo chỉ còn chạy trên máy chủ (cần Chrome trên VPS, xem mục v0.37.0). Trên từng máy từng cài extension, mở `chrome://extensions`, bấm **Xóa** ở thẻ "BacklinkAZ: Quét quảng cáo đối thủ", rồi xóa thư mục đã giải nén. Extension còn cài thì cũng không gửi được gì nữa: tool trả lời "đã gỡ".

## Nâng cấp lên v0.37.0

1. Chạy trên **VPS 116.118.2.13**, sau khi đã merge pull request của v0.37.0: `bash /root/deploy-tool.sh`, rồi Ctrl + F5. Cơ sở dữ liệu tự nâng lên schema 39 (thêm bảng `ads_jobs`).
2. Cài Chrome, chạy trên **VPS 116.118.2.13** bằng root (một lần):

   ```bash
   # VPS 116.118.2.13
   wget -O /tmp/chrome.deb https://dl.google.com/linux/direct/google-chrome-stable_current_amd64.deb && apt install -y /tmp/chrome.deb && rm /tmp/chrome.deb
   ```

3. Kiểm tra, chạy trên **VPS 116.118.2.13**:

   ```bash
   # VPS 116.118.2.13
   cd /www/wwwroot/tool.backlinkaz.com && php bin/render-check.php
   ```

   Đúng thì có dòng "Phiên bản …, chạy dưới tài khoản nobody". Sau tối đa 1 phút, ô **Quét trên máy chủ** ở trang Google ADS → Quét dự án hết báo "Máy chủ chưa quét được".

Nhật ký của tiến trình quét: `storage/ads-worker.log`. Mỗi lần quét, Chrome chiếm khoảng 300–500 MB RAM và tự đóng khi xong.

## Nâng cấp lên v0.36.2

Chạy trên **VPS 116.118.2.13**, sau khi đã merge pull request của v0.36.2: `bash /root/deploy-tool.sh`, rồi Ctrl + F5. Không đổi cơ sở dữ liệu.

Sau đó cập nhật extension lên 1.0.1 trên từng máy đang dùng: trang Google ADS → Quét dự án → Cài extension → Tải extension (zip), giải nén **đè lên thư mục cũ**, mở `chrome://extensions` và bấm nút tải lại (mũi tên vòng) ở thẻ extension. Khóa đã lưu trong extension vẫn giữ.

## Nâng cấp lên v0.36.1

Chạy trên **VPS 116.118.2.13**, sau khi đã merge pull request của v0.36.1: `bash /root/deploy-tool.sh`, rồi Ctrl + F5. Không đổi cơ sở dữ liệu. Công cụ quét quảng cáo nằm ở menu **Google ADS → Quét dự án**.

## Nâng cấp lên v0.36.0

Chạy trên **VPS 116.118.2.13**, sau khi đã merge pull request của v0.36.0: `bash /root/deploy-tool.sh`, rồi Ctrl + F5 (bắt buộc, bản này đổi CSS). Cơ sở dữ liệu tự nâng lên schema 38 ở lần mở trang đầu tiên: chỉ thêm 7 bảng mới, không sửa bảng cũ.

Dùng thử: menu **Google ADS → Quét dự án** (từ v0.36.1; ở v0.36.0 là Tên miền → Quảng cáo đối thủ) → Cài extension: tạo khóa, tải zip, giải nén, mở `chrome://extensions`, bật Developer mode, Load unpacked chọn thư mục vừa giải nén. Mở extension, dán khóa, gõ tên miền sàn rồi bấm Quét. Kết quả tự gửi về trang Quảng cáo đối thủ.

Extension gửi kết quả tới `https://tool.backlinkaz.com/api/ads/...` kèm header `Authorization`. nginx của aaPanel chuyển header này cho PHP sẵn; nếu nút "Kiểm tra" trong extension báo khóa sai dù khóa đúng, kiểm tra cấu hình nginx có xóa header Authorization không.

## Nâng cấp lên v0.35.0

Merge các pull request theo thứ tự (#51 tới bản này; hoặc chỉ merge bản này vì đã chứa các bản trước). Chạy trên **VPS 116.118.2.13**: `bash /root/deploy-tool.sh`, rồi Ctrl + F5. Cơ sở dữ liệu tự nâng lên schema 37.

Dùng: Cài đặt → Cài đặt AI → dán API key Claude (console.anthropic.com), chọn mô hình, đặt trần token, "Thử kết nối". Dự án → tab **AI**. VPS cần gọi ra được `api.anthropic.com` cổng 443.

## Nâng cấp lên v0.34.0

Merge các pull request theo thứ tự (hoặc chỉ bản này). Chạy trên **VPS 116.118.2.13**: `bash /root/deploy-tool.sh`, rồi Ctrl + F5. Cơ sở dữ liệu tự nâng lên schema 36.

Dùng: Dự án → tab Từ khóa → tích các từ khóa chính → "★ Quan trọng" → khung "Thứ hạng thật trên Google (Serper)": bật, chọn độ sâu, đặt trần credit, Lưu, rồi "Check ngay" để thử.

## Nâng cấp lên v0.33.0

Merge các pull request theo thứ tự (hoặc chỉ bản này). Chạy trên **VPS 116.118.2.13**: `bash /root/deploy-tool.sh`, rồi Ctrl + F5. Cơ sở dữ liệu tự nâng lên schema 35.

Thiết lập bot: Telegram → @BotFather → `/newbot` → chép khóa bot → tool: Cài đặt → Cài đặt Telegram → dán khóa, Lưu → mở bot trong Telegram, bấm Start → "Tìm chat id" → "Dùng chat này" → "Gửi tin thử". VPS cần gọi ra được `api.telegram.org` cổng 443 (bot VPS Agent trên cùng máy đã làm được việc này).

## Nâng cấp lên v0.32.0

Merge pull request theo thứ tự (#51, #52, rồi bản này; hoặc chỉ merge bản này vì đã chứa các bản trước). Chạy trên **VPS 116.118.2.13**: `bash /root/deploy-tool.sh`, rồi Ctrl + F5. Cơ sở dữ liệu tự nâng lên schema 34.

Sau khi cài: Cài đặt → Cài đặt SE Ranking → khóa cũ thành "Tài khoản 1"; thêm các tài khoản khác ở ô "Thêm tài khoản". Kiểm tra số dư từng tài khoản không tốn credit. Dự án → tab **Đối thủ** → thêm tên miền đối thủ.

## Nâng cấp lên v0.31.0

Merge theo thứ tự pull request của **v0.30.1** rồi **v0.31.0** (Create a merge commit). Chạy trên **VPS 116.118.2.13**: `bash /root/deploy-tool.sh`, rồi Ctrl + F5 (bắt buộc, bản này đổi CSS và JS). Cơ sở dữ liệu tự nâng lên schema 33: thêm 5 bảng `pj_*` mới và 3 cột, không sửa dữ liệu cũ.

Dùng thử: mở một dự án → tab **Giai đoạn & KPI** → "Tạo 3 giai đoạn theo tháng" → Sửa giai đoạn đầu, đặt mục tiêu. Tab **Backlink & tài sản**: dán link đã đặt. Tab **Chi phí**: thêm khoản chi. **Thông tin dự án**: nhập phí khách trả, tạo link báo cáo.

## Nâng cấp lên v0.30.1

Chạy trên **VPS 116.118.2.13**, sau khi đã merge pull request của v0.30.1: `bash /root/deploy-tool.sh`, rồi Ctrl + F5 (bắt buộc, bản này đổi CSS và JS). Cơ sở dữ liệu tự thêm cột `sites.gsc_email`.

Dùng: Search Console → bước 3 → "Đăng nhập email quản lý website này" ở từng website. Không cần sửa gì trong Google Cloud: địa chỉ chuyển về (redirect URI) vẫn là `/google/callback`.

## Nâng cấp lên v0.30.0

Chạy trên **VPS 116.118.2.13**, sau khi đã merge pull request của v0.30.0: `bash /root/deploy-tool.sh`, rồi Ctrl + F5 (bắt buộc, bản này đổi CSS và JS). Cơ sở dữ liệu tự nâng lên schema 31 ở lần mở trang đầu tiên: chỉ thêm 5 bảng `pj_*`, không sửa bảng cũ.

Dùng thử: menu **Quản lý dự án → Dự án SEO** → Tạo dự án mới, chọn website đã nối Search Console → tab Từ khóa, dán từ khóa hoặc tích từ khóa gợi ý. Thứ hạng lấy ngay khi thêm, sau đó cron lấy mỗi ngày một lần.

## Nâng cấp lên v0.29.2

Chạy trên **VPS 116.118.2.13**, sau khi đã merge pull request của v0.29.2: `bash /root/deploy-tool.sh`, rồi Ctrl + F5 (bắt buộc, bản này đổi CSS và JS). Không đổi cơ sở dữ liệu.

Check link & index: trong từng lô, bấm nút ở tiêu đề cột (#, Link, Mã trạng thái, Index, Link về site, Đã check) để sắp xếp, bấm lần nữa để đổi chiều. Bộ lọc, chuyển trang và tệp xuất giữ cách xếp đang xem.

## Nâng cấp lên v0.29.1

Chạy trên **VPS 116.118.2.13**, sau khi đã merge pull request của v0.29.1: `bash /root/deploy-tool.sh`, rồi Ctrl + F5 (bắt buộc, bản này đổi CSS và JS). Không đổi cơ sở dữ liệu.

Check link & index: danh sách lô có ô tick, nút "Xóa lô đã chọn" và nút "Xóa lô" ở từng dòng; trang lô có nút "Xóa lô" ở đầu trang. Lô đã xóa không khôi phục được, kể cả link báo cáo đã gửi khách.

## Nâng cấp lên v0.29.0

**Check index và Check link gộp thành một mục "Check link & index".** Chạy trên **VPS 116.118.2.13**, sau khi đã merge pull request của v0.29.0:

```bash
# VPS 116.118.2.13: lưu bản sao bảng lc_batches trước khi cập nhật (bản này sửa 3 cột của bảng đó). Lệnh dùng kết nối của chính tool, không in mật khẩu
php -r 'require "/www/wwwroot/tool.backlinkaz.com/app/bootstrap.php"; $f = "/root/lc_batches-truoc-v0.29.0.json"; $r = rows("SELECT * FROM lc_batches"); file_put_contents($f, json_encode($r, JSON_UNESCAPED_UNICODE)); echo count($r) . " lo da luu vao $f\n";'
# VPS 116.118.2.13: cập nhật
bash /root/deploy-tool.sh
```

Sau khi cập nhật: Ctrl + F5 (bắt buộc, bản này đổi CSS và JS).

Lần mở trang đầu tiên sau khi cập nhật, cơ sở dữ liệu tự nâng lên APP_SCHEMA 30:

- Thêm cột `lc_batches.origin` và ghi loại gốc của từng lô: `index`, `link`, hoặc `index:0` với lô Check index từng tắt "Mở thử từng link".
- Lô Check index cũ thành lô chung với kiểu "Tình trạng link + index tất cả link", đúng cách chúng vẫn chạy. Lô Check link cũ giữ kiểu đang có.
- Mọi lô đều mở thử link. Lô Check index cũ từng tắt "Mở thử từng link" sẽ có mã trạng thái từ lần check lại kế tiếp.
- Không sửa link, kết quả, lịch tự check lại hay link báo cáo đã gửi khách.

Thay đổi nhìn thấy:

- Menu còn một mục "Check link & index" (`/link-check`). Địa chỉ `/index-check` tự chuyển về mục này. Mọi lô cũ nằm chung một danh sách.
- Form tạo lô có "Kiểu check" với ba kiểu. Kiểu mặc định "Tình trạng link + index link còn sống" không hỏi Google với link chết (404, 410, tên miền mất) và link chuyển hướng sang trang khác; link bị trang chặn công cụ (403, 5xx) hoặc chỉ đổi http sang https vẫn được hỏi. **Điểm khác với kiểu "link 2xx" của Check link trước đây:** kiểu đó bỏ qua mọi link không trả mã 2xx.
- Không còn ô "Mở thử từng link".
- Trang lô: cột Mã trạng thái (kèm chuỗi chuyển hướng) và cột Index cho mọi lô; ghi chú của từng link nằm ngay dưới link; không còn cột HTTP và cột Ghi chú.
- Báo cáo gửi khách và tệp xuất theo một mẫu: STT, Link, Mã trạng thái, Ý nghĩa, Chuỗi chuyển hướng, Index, Ngày kiểm tra, Link về website khách (nếu có), Ghi chú. Tên tệp bắt đầu bằng `bao-cao-check-link-index-`.

Quay lại bản cũ nếu cần: chạy lại mã v0.28.2 thì lô Check index cũ hiện ở mục Check link (không mất dữ liệu). Muốn trả đúng mục cũ, chạy trong cơ sở dữ liệu `sql_tool_backlinkaz_com`: `UPDATE lc_batches SET kind = 'index', check_live = CASE WHEN origin = 'index:0' THEN 0 ELSE 1 END WHERE origin LIKE 'index%';` rồi đặt lại `schema` trong bảng `meta` về 29.

Chưa kiểm tra được trước khi phát hành: bước nâng cấp cơ sở dữ liệu mới chạy trên SQLite của sandbox, chưa chạy trên MariaDB.

## Nâng cấp lên v0.28.2

Chạy trên **VPS 116.118.2.13**, sau khi đã merge pull request của v0.28.2: `bash /root/deploy-tool.sh`, rồi Ctrl + F5 (bắt buộc, vì bản này đổi tệp CSS). Không đổi cơ sở dữ liệu, không cần tạm dừng lô đang chạy.

Trang lô của Phân tích tên miền: mỗi tiêu đề cột là một nút sắp xếp có viền và biểu tượng hai mũi tên; nút đang dùng có nền xanh.

## Nâng cấp lên v0.28.1

Chạy trên **VPS 116.118.2.13**, sau khi đã merge pull request của v0.28.1: `bash /root/deploy-tool.sh`, rồi Ctrl + F5. Không đổi cơ sở dữ liệu, không cần tạm dừng lô đang chạy.

Trang lô của Phân tích tên miền: bấm tiêu đề cột để sắp xếp, bấm lần nữa để đổi chiều. Tệp xuất theo thứ tự đang xem.

## Nâng cấp lên v0.28.0

Có công cụ mới **Phân tích tên miền** (nhóm Tên miền): dán danh sách tên miền, lấy số ref domain, backlink, điểm uy tín và traffic tự nhiên ước tính từ Data API của SE Ranking. Công cụ chỉ chạy khi quản trị viên đã dán API key.

1. Merge pull request của v0.28.0, rồi chạy trên **VPS 116.118.2.13**: `bash /root/deploy-tool.sh`, sau đó Ctrl + F5. Cơ sở dữ liệu tự thêm 3 bảng `sr_batches`, `sr_items`, `sr_domains` (APP_SCHEMA 29). Không cần tạm dừng lượt quét hay lô nào đang chạy. Không cần thêm cron: tác vụ cron mỗi phút sẵn có chạy luôn hàng đợi mới.
2. Chỉ đăng ký tài khoản dùng thử SE Ranking **sau khi** bước 1 xong, vì 14 ngày dùng thử tính từ lúc đăng ký. Lấy **Data API key** trong tài khoản SE Ranking (mục API).
3. Đăng nhập tool bằng tài khoản quản trị viên, vào **Cài đặt → Mở Cài đặt SE Ranking**, dán API key, bấm Lưu. Khóa được mã hóa khi lưu và không hiển thị lại. Không ghi khóa vào `config.php`, không gửi khóa qua chat.
4. Kiểm tra trên **VPS 116.118.2.13** (lệnh không in khóa ra màn hình):

```bash
# VPS 116.118.2.13: chỉ kiểm tra khóa và số dư, không tốn credit
php /www/wwwroot/tool.backlinkaz.com/bin/seranking-check.php --free
# VPS 116.118.2.13: thử lấy dữ liệu thật của 2 tên miền, tốn khoảng 130 credit
php /www/wwwroot/tool.backlinkaz.com/bin/seranking-check.php
```

Lệnh thứ hai phải báo "ĐỌC ĐƯỢC" ở cả ba dòng: Ref domain và backlink, Điểm uy tín tên miền, Traffic tự nhiên. Nếu có dòng "CHƯA đọc được", gửi toàn bộ kết quả cho người phát triển trước khi tạo lô.

Giá theo bảng credit của SE Ranking (đọc ngày 17/12/2026): ref domain và backlink 10 credit mỗi tên miền, điểm uy tín 5 credit, traffic 100 credit. 100.000 credit của tài khoản dùng thử đủ cho khoảng 869 tên miền với cả ba loại, hoặc 10.000 tên miền nếu chỉ lấy ref domain. Tên miền đã lấy trong 30 ngày được dùng lại, không tốn credit. Một lô không vượt quá 30.000 credit (đổi được ở Cài đặt SE Ranking).

Tùy chọn trong `config.php` (không bắt buộc): `'seranking_gap_ms' => 1200` là số mili giây giữa hai yêu cầu; tài khoản dùng thử bị giới hạn 1 yêu cầu mỗi giây nên không đặt thấp hơn 1000.

Chưa kiểm tra được trước khi phát hành: bản này mới chạy với máy chủ giả lập dựng theo tài liệu API, chưa gọi API thật của SE Ranking và chưa chạy trên MariaDB. Vì vậy bước 4 là bắt buộc.

## Nâng cấp lên v0.27.5

Chạy trên VPS 116.118.2.13, sau khi đã merge pull request của v0.27.5: `bash /root/deploy-tool.sh`, rồi Ctrl + F5. Không đổi cơ sở dữ liệu, không cần tạm dừng lượt quét đang chạy.

Quét Google Maps có thêm dòng lưu ý: khi lượt quét bị treo vì Google chặn, bấm Tạm dừng và chạy lại vào ngày hôm sau (quản trị viên bấm Chạy tiếp ở thông báo, rồi bấm Quét tiếp ở lượt quét).

## Nâng cấp lên v0.27.4

Nếu có lượt Quét Google Maps đang chạy, bấm **Tạm dừng** ở trang lượt quét trước. Sau đó chạy trên VPS 116.118.2.13, khi đã merge pull request của v0.27.4: `bash /root/deploy-tool.sh`, rồi Ctrl + F5 và bấm **Quét tiếp**. Cơ sở dữ liệu tự nâng lên schema 28 (1 cột mới).

Mục "Ngoài khu vực" của lượt quét có dòng giải thích và hai nhóm: "Sát ranh giới (trong 5 km)" và "Ở xa". Lượt quét đã có được tính khoảng cách ở lần mở trang đầu tiên. Cách quét và số lượt gọi Google không đổi.

## Nâng cấp lên v0.27.3

Chạy trên VPS 116.118.2.13, sau khi đã merge pull request của v0.27.3: `bash /root/deploy-tool.sh`, rồi Ctrl + F5. Không đổi cơ sở dữ liệu.

Trang Check index: ô "Tự check lại link chưa index sau …" không còn tích sẵn khi tạo lô mới. Các lô đã có không đổi; muốn một lô tự check lại thì tích ô này lúc tạo, hoặc bật trong phần sửa của lô.

## Nâng cấp lên v0.27.2

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.27.2: `bash /root/deploy-tool.sh`, rồi Ctrl + F5. Không đổi cơ sở dữ liệu. Sau đó chạy lệnh kiểm tra, cũng trên VPS 103.195.238.177 (4 đến 7 yêu cầu tới Google, khoảng 35 giây):

```bash
php /www/wwwroot/tool.backlinkaz.com/bin/maps-check.php
```

- Dòng cuối "Quét được từ máy chủ này, bằng cách dựng từ mẫu": tạo lượt quét được ngay; lệnh đã giữ sẵn mẫu cho lượt quét dùng.
- Dòng cuối "CHƯA quét được lúc này": cả hai trang vừa mở đều đưa link có chữ ký. Chạy lại lệnh sau vài phút.
- Trong lúc quét, trang nào đưa link có chữ ký thì công cụ bỏ qua. Nếu 10 trang liên tiếp như vậy, mọi lượt quét nghỉ 3 giờ rồi tự thử lại; trang Quét Google Maps hiện thông báo kèm giờ thử lại.

## Nâng cấp lên v0.27.1

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.27.1: `bash /root/deploy-tool.sh`, rồi Ctrl + F5. Cơ sở dữ liệu tự nâng lên schema 27 (2 cột mới). Sau đó chạy lại lệnh kiểm tra, cũng trên VPS 103.195.238.177 (5 đến 7 yêu cầu tới Google, khoảng 35 giây):

```bash
php /www/wwwroot/tool.backlinkaz.com/bin/maps-check.php
```

- Ba dòng KẾT QUẢ cuối cho biết: link nguyên văn của trang có hoạt động không (và link có chữ ký hay không), dựng từ mẫu có hoạt động không, và máy chủ quét được theo cách nào.
- "Quét được từ máy chủ này, theo cách 2 lượt gọi mỗi ô": công cụ đi theo link của từng trang, không lật trang. Số lượt gọi nhiều hơn khoảng 3 đến 5 lần so với cách dựng từ mẫu; nên quét khu vực nhỏ hoặc từ khóa hẹp trước.
- Lượt quét đã tạo ở v0.27.0 và đang ở trạng thái "Dừng vì lỗi": mở lượt quét, bấm "Thử lại".

## Nâng cấp lên v0.27.0

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.27.0: `bash /root/deploy-tool.sh`, rồi Ctrl + F5. Cơ sở dữ liệu tự nâng lên schema 26 ở lần mở tool đầu tiên (4 bảng mới). Không cần cài thêm gì trên VPS và không cần API key.

**Quét Google Maps** nằm ở menu bên trái, nhóm Khách hàng. Trước lượt quét đầu tiên, nên chạy lệnh kiểm tra (chạy trên VPS 103.195.238.177, gửi 4 yêu cầu tới Google, mất khoảng 20 giây):

```bash
php /www/wwwroot/tool.backlinkaz.com/bin/maps-check.php
```

- Dòng cuối phải là "KẾT QUẢ: lấy được dữ liệu Google Maps từ máy chủ này". Dòng "lật trang HOẠT ĐỘNG / KHÔNG hoạt động" cho biết công cụ sẽ lật trang hay chỉ chia ô; cả hai cách đều quét đủ, cách chỉ chia ô tốn nhiều lượt gọi hơn.
- Nên bắt đầu bằng một khu vực nhỏ (một thành phố) với một từ khóa, xem số lượt gọi và thời gian, rồi mới quét cả tỉnh.
- Tốc độ: 5 giây một lượt gọi. Khi mở trang lượt quét, trang tự gọi liên tục (khoảng 700 lượt mỗi giờ); khi đóng trang, cron gọi khoảng 5 đến 8 lượt mỗi phút. Trần mặc định 5.000 lượt mỗi ngày.
- Khi Google giới hạn, trang Quét Google Maps hiện thông báo màu vàng và mọi lượt quét dừng. Nên chờ vài giờ rồi quản trị viên bấm "Chạy tiếp". Nếu bị giới hạn nhiều lần, tăng giãn cách lên 8 đến 10 giây ở "Cài đặt của quản trị viên".
- Mặc định chỉ quản trị viên dùng được. Bật cho mọi tài khoản ở cùng khung cài đặt đó.
- Tùy chọn trong `config.php` (không bắt buộc): `maps_gap_ms` (mặc định 5000), `maps_daily_cap` (mặc định 5000). Giá trị lưu ở trang cài đặt được ưu tiên hơn.

## Nâng cấp lên v0.26.0

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.26.0: `bash /root/deploy-tool.sh`, rồi Ctrl + F5. Cơ sở dữ liệu tự nâng lên schema 25 ở lần mở tool đầu tiên (1 bảng mới, 3 cột mới). Nhận biết phân trang, các mục robots.txt, sitemap và tệp bị chặn có kết quả từ lần quét toàn bộ kế tiếp của mỗi website; không cần cài thêm gì.

**Dựng trang bằng Chrome (tùy chọn, mặc định tắt).** Chỉ cần làm khi muốn dùng các mục kiểm tra JavaScript. Chạy trên VPS 103.195.238.177, cần quyền root:

```bash
wget -O /tmp/chrome.deb https://dl.google.com/linux/direct/google-chrome-stable_current_amd64.deb
apt install -y /tmp/chrome.deb
rm /tmp/chrome.deb
php /www/wwwroot/tool.backlinkaz.com/bin/render-check.php https://brokerdossier.com/
```

- Ba lệnh đầu cài Google Chrome (khoảng 400 MB ổ đĩa kèm thư viện). Chrome không chạy nền: công cụ chỉ mở nó trong lúc dựng trang rồi tắt.
- Lệnh cuối kiểm tra và dựng thử một trang. Dòng cuối in ra phải là "KẾT QUẢ: dựng trang được"; lệnh cũng in thời gian và bộ nhớ Chrome dùng trên chính VPS này.
- Nếu lệnh báo `proc_open: BỊ TẮT`: mở tệp php.ini mà lệnh in ra (tệp của PHP dòng lệnh, trên aaPanel thường là `php-cli.ini`) và bỏ `proc_open` khỏi dòng `disable_functions`. Chỉ cần sửa cho PHP dòng lệnh; không cần bật `proc_open` cho PHP của các website (FPM).
- Sau đó bật cho từng website: Tổng quan → Phạm vi quét → "Số trang dựng mỗi lần quét" (chỉ quản trị viên). Nên bắt đầu với 50 trang cho một website rồi xem thời gian quét.
- Tài nguyên: mỗi lúc một Chrome, một tab, khoảng 300–500 MB RAM và một nhân CPU trong lúc dựng; mỗi trang 1–5 giây. Công cụ không mở Chrome khi RAM trống dưới 500 MB. Mọi website đều được quét lại mỗi 7 ngày, nên tổng số trang dựng mỗi tuần bằng tổng "số trang dựng" của các website đang bật.
- Chrome chạy dưới tài khoản `nobody`, không phải root. Nên để `config.php` ở quyền 640 (`chmod 640 /www/wwwroot/tool.backlinkaz.com/config.php`) để tài khoản đó không đọc được.
- Gỡ bỏ: nhập 0 ở các website đang bật, rồi `apt remove -y google-chrome-stable` trên VPS.
- Tùy chọn trong `config.php` (không bắt buộc): `chrome_bin` (đường dẫn Chrome nếu cài chỗ khác), `render_user` (mặc định `nobody`), `render_max_pages` (trần mỗi website, mặc định 300), `render_wait_ms` (mặc định 12000), `render_min_free_mb` (mặc định 500), `render_max_load` (mặc định gấp đôi số nhân CPU).

## Nâng cấp lên v0.25.0

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.24.0 rồi tới v0.25.0: `bash /root/deploy-tool.sh`, rồi Ctrl + F5. Cơ sở dữ liệu tự nâng lên schema 24 ở lần mở tool đầu tiên (3 bảng mới, 5 cột mới). Nếu chưa cài từ điển chính tả của v0.24.0 thì chạy thêm lệnh `apt` ở mục dưới.

Mục ảnh hỏng và tệp CSS / JavaScript hỏng có kết quả từ lần quét toàn bộ kế tiếp. Quét lại theo danh sách URL dùng được ngay với website đã có ít nhất một lần quét toàn bộ.

## Nâng cấp lên v0.24.0

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.24.0:

```
apt install -y hunspell-en-us hunspell-en-gb hunspell-es
bash /root/deploy-tool.sh
```

Lệnh `apt` chỉ cài file từ điển (khoảng 10 MB, không chạy nền) và chỉ cần chạy một lần. Không cài thì mục chính tả tự tắt, các mục khác vẫn chạy. Sau đó bấm Ctrl + F5. Không đổi cấu trúc bảng. Kết quả có từ lần quét kế tiếp của mỗi website. Từ đúng mà bị báo (tên riêng, thuật ngữ) thì thêm vào Cài đặt → Kiểm tra chính tả → Từ bỏ qua.

## Nâng cấp lên v0.23.0

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.22.5 rồi tới v0.23.0: `bash /root/deploy-tool.sh`, rồi Ctrl + F5. Cơ sở dữ liệu tự nâng lên schema 23 (thêm một cột vào bảng `img_sizes`) ở lần mở tool đầu tiên. Các mục kiểm tra mới có kết quả từ lần quét kế tiếp của mỗi website. Cảnh báo lỗi mức Cao mới có từ lần quét kế tiếp. Các mục kiểm tra mới đều ở mức Trung bình hoặc Thấp, nên không gây cảnh báo nhầm ngay sau khi nâng cấp.

## Nâng cấp lên v0.22.5

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.22.5: `bash /root/deploy-tool.sh`, rồi Ctrl + F5. Không đổi cấu trúc bảng, không gọi thêm API: các nhóm mới dùng số liệu sẵn có (kết quả kiểm tra URL của Google, lần quét gần nhất, số liệu GA4).

## Nâng cấp lên v0.22.4

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.22.4: `bash /root/deploy-tool.sh`. Không đổi cấu trúc bảng. Lần quét tiếp theo của mỗi website sẽ dùng cách đếm mới, nên số lỗi nofollow, link hỏng và trang trùng do tham số utm sẽ giảm. Muốn thấy ngay thì bấm quét lại website đó.

## Nâng cấp lên v0.22.3

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.22.3: `bash /root/deploy-tool.sh`, rồi Ctrl + F5. Chỉ đổi giao diện.

## Nâng cấp lên v0.22.2

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.22.2: `bash /root/deploy-tool.sh`, rồi Ctrl + F5. Chỉ đổi giao diện.

## Nâng cấp lên v0.22.1

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.22.1: `bash /root/deploy-tool.sh`. Chỉ đổi giao diện (CSS, biểu tượng tab), không đổi cấu trúc bảng. Nếu trình duyệt còn giao diện cũ, bấm Ctrl + F5.

## Nâng cấp lên v0.22.0

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.22.0: `bash /root/deploy-tool.sh`. APP_SCHEMA 22 tự tạo bảng `co_runs`. Công cụ dùng tài khoản Serper đã cài ở Cài đặt Serper (1 credit mỗi lần phân tích) và cùng quyền dùng với Check index / Check link.

## Nâng cấp lên v0.21.0

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.21.0: `bash /root/deploy-tool.sh`. APP_SCHEMA 21 tự tạo bảng `ga_pages` và các cột `sites.ga_*`. Để dùng GA4: trong Google Cloud bật **Google Analytics Admin API** và **Google Analytics Data API**, ở Google Auth Platform → Data Access thêm quyền `https://www.googleapis.com/auth/analytics.readonly`; rồi ở Tổng quan của website bấm "Cho phép đọc Google Analytics" và chọn property.

## Nâng cấp lên v0.20.0

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.20.0: `bash /root/deploy-tool.sh`. APP_SCHEMA 20 tự tạo bảng `psi` và cột `sites.psi_at`. Để bật đo tốc độ: trong Google Cloud bật **PageSpeed Insights API**, tạo API key (nên giới hạn chỉ cho API này), dán vào Cài đặt của công cụ. Cron tự đo mỗi website theo lịch.

## Nâng cấp lên v0.19.0

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.19.0: `bash /root/deploy-tool.sh`. APP_SCHEMA 19 tự thêm bảng `url_hreflang`, cột `urls.simhash`, `urls.link_score`. Các mục mới có sau lần quét tiếp theo của từng website.

## Nâng cấp lên v0.18.0

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.18.0: `bash /root/deploy-tool.sh`. APP_SCHEMA 18 tự tạo bảng `ext_links`, `ext_refs`. Link ra ngoài có sau lần quét tiếp theo của từng website. Cấu hình tùy chọn trong config.php: `ext_check` (true / false), `ext_check_max` (mặc định 500), `ext_timeout` (10 giây), `ext_batch_seconds` (25 giây mỗi lượt cron).

## Nâng cấp lên v0.17.1

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.17.1: `bash /root/deploy-tool.sh`. Không đổi cấu trúc bảng. Hàm xếp ưu tiên: `gi_todo()` trong `app/Insights.php`.

## Nâng cấp lên v0.17.0

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.17.0: `bash /root/deploy-tool.sh`. APP_SCHEMA 17 tự tạo bảng `img_sizes` và cột `urls.click_depth`, `urls.body_hash` ở lần mở tool đầu tiên. Các mục kiểm tra mới chỉ có sau lần quét tiếp theo của từng website (quét lại tay hoặc chờ lịch quét hằng tuần). Điểm audit có thể giảm vì có thêm lỗi mức Trung bình.

## Nâng cấp lên v0.16.2

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.16.2: `bash /root/deploy-tool.sh`. APP_SCHEMA 16: tự thêm cột `dh_jobs.blocked` ở lần mở tool đầu tiên, không cần chạy lệnh nào khác. Lô đã tạo trước đó (vd. lô coingecko.com báo "website có thể đã chết") cũng hiện nút "Quét lại bằng Wayback" vì không đọc được trang nào.

## Nâng cấp lên v0.16.1

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.16.1: `bash /root/deploy-tool.sh`. Không đổi cấu trúc bảng. Sắp xếp phía máy chủ: `gx_sort_th()` (`?sort=&dir=`); phía trình duyệt: `table[data-sort-table]` trong `public/assets/domains.js` tự nhận kiểu cột khi tiêu đề không khai báo `data-sort`.

## Nâng cấp lên v0.16.0

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.16.0: `bash /root/deploy-tool.sh`. Schema 15: thêm bảng `gsc_pages`, `gsc_days`, `gsc_page_days`, `gsc_dims`, `url_links`, `url_changes`; thêm cột `urls.body_fold`, `content_hash`, `first_seen`, `gsc_rich`, `gsc_rich_verdict`, `sites.gsc_sync`, `gsc_data_at`.

- Sau khi cài: website đã kết nối Search Console tự lấy số liệu trong vòng vài phút (cron). Bấm **Quét lại toàn bộ** cho từng website để tool lưu nội dung và link nội bộ (cần cho nhóm “Từ khóa chưa có trong nội dung” và gợi ý link nội bộ); lịch sử sửa bài bắt đầu ghi từ lần quét sau đó.
- `app/GscData.php`: `gd_sync()` chạy 14 bước (theo ngày 16 tháng; trang 28 ngày, 28 ngày trước, 90 ngày, 90 ngày trước; Discover, News, hình ảnh; từ khóa × trang; thiết bị, quốc gia cho website và từng trang; trang × ngày 180 ngày), mỗi lần hỏi 25.000 dòng, trạng thái lưu ở `sites.gsc_sync`. Số liệu kết thúc trước hôm nay 3 ngày (Google chốt số liệu sau 2–3 ngày).
- `app/Insights.php`: các hàm `gi_*` cho 13 nhóm; tỷ lệ nhấp thường gặp theo vị trí ở `gi_ctr_expected()`.
- `app/views_insights.php`: `/sites/<id>` (tổng quan), `/sites/<id>/insights?i=<nhóm>` (thêm `&export=csv`), `/sites/<id>/urls`, `/sites/<id>/url/<id>`.
- Chạy thử với Search Console giả lập: `'gsc_api_base' => 'http://127.0.0.1:8092/gsc'` trong `config.php`.

## Nâng cấp lên v0.15.1

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.15.1: `bash /root/deploy-tool.sh`. Bỏ công cụ Ước tính traffic; cron tự xóa bảng `tr_lookups`, `tr_cf`, cài đặt `tr_cf_token` và thư mục `storage/traffic/` một lần (cài đặt `tr_removed`).

## Nâng cấp lên v0.15.0

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.15.0: `bash /root/deploy-tool.sh`. Schema 14: thêm bảng `tr_lookups`, `tr_cf`. Sau khi cài: đăng nhập quản trị viên → Cài đặt → **Mở Cài đặt dữ liệu traffic** → chọn số tháng → **Tải dữ liệu** (cron tải nền, khoảng 1 phút mỗi tháng dữ liệu). VPS cần ra được `raw.githubusercontent.com` và `tranco-list.eu`.

- `app/Traffic.php`: mỗi tháng CrUX (`origin,rank`) đổi origin sang tên miền đăng ký (PSL), giữ bậc nhỏ nhất của các tên miền con, ghi `storage/traffic/crux/<YYYYMM>.bin` (bản ghi 12 byte: 8 byte đầu md5 tên miền + bậc big-endian, xếp theo khóa, tìm nhị phân). Tranco: `storage/traffic/tranco/latest.bin` cùng định dạng. `tr_runner()` (cron, khóa `storage/traffic/run.lock`) chạy khi được yêu cầu, và mỗi ngày kiểm tra tháng mới / Tranco cũ hơn 6 ngày.
- `app/views_traffic.php`: `/traffic`, `/traffic/history/<id>`, `/traffic/site?d=`, `/settings/traffic`. Cloudflare Radar `GET /radar/ranking/domain/<tên>?includeTopLocations=true`, lưu đệm 7 ngày trong `tr_cf`.

## Nâng cấp lên v0.14.1

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.14.1: `bash /root/deploy-tool.sh`. Không đổi cấu trúc bảng.

## Nâng cấp lên v0.14.0

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.14.0: `bash /root/deploy-tool.sh`. Schema 13: thêm bảng `dw_lists`, `dw_items`, `dw_events` (tự tạo ở lần mở trang đầu tiên).

- `app/DomainWatch.php`: `dw_run_queue()` (cron, tối đa 10 giây mỗi phút) tra các tên tới lịch bằng `dc_check()` (tách từ `dc_run()` của Check tên miền: RDAP → WHOIS → DNS, hỏi thêm DNS, tên bị giữ / giá cao cấp, đuôi cần hỏi nhà đăng ký). Lịch: `dw_next()`. Đổi kết luận hoặc ngày hết hạn lùi xa hơn (gia hạn) → `dw_events` + `change_text`, `changed_at`.
- `app/views_watch.php`: `/domain-watch` (tổng, Cần chú ý, tạo lô, dán tay), `/domain-watch/<id>` (lô), `POST /domain-watch/add` (từ lô Check tên miền: `from=dc&batch=&ids[]|one`; từ lô ref domain: `from=rd&lot=&domain|domains`). Lô chọn gần nhất nhớ trong cookie `dw_last`.

## Nâng cấp lên v0.13.2

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.13.2: `bash /root/deploy-tool.sh`. Không đổi cấu trúc bảng. Lần chạy cron đầu tiên (`dc_fix_0132()`, cài đặt `dc_fix_0132`) chuyển các tên `available` ngoài `DC_FREE_RELIABLE` (com, net, org, info, biz) sang kết luận `ask_reg`.

## Nâng cấp lên v0.13.1

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.13.1: `bash /root/deploy-tool.sh`. Không đổi cấu trúc bảng; chỉ chuyển công cụ `refdomain` sang nhóm `domain` trong `app/catalog.php`.

## Nâng cấp lên v0.13.0

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.13.0: `bash /root/deploy-tool.sh`. Schema 12: thêm bảng `rd_lookups` (tự tạo ở lần mở trang đầu tiên).

- `/refdomains`: POST tra danh sách → lưu một dòng `rd_lookups` (kết quả dạng chữ "tên, ref domain, điểm, hạng" mỗi dòng, khoảng 30 byte / tên; 10.000 tên ≈ 300 KB) rồi chuyển tới `/refdomains/history/<id>`. Cùng người, cùng danh sách (md5 của danh sách đã sắp xếp) và cùng bản dữ liệu thì mở lô cũ, không tra lại.
- `/refdomains/history/<id>`: xem lại, xuất file từ kết quả đã lưu, đổi tên, tra lại theo bản dữ liệu mới, xóa. `/refdomains?q=<tên>` tìm tên trong các lô đã tra.
- Wayback: `wr_enqueue()` bỏ đường dẫn `/cdn-cgi/`.

## Nâng cấp lên v0.12.1

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.12.1: `bash /root/deploy-tool.sh`. Không đổi cấu trúc bảng.

- Trang việc khôi phục: tiến độ = (trang + file tĩnh đã xử lý) / tổng, kèm số mục còn lại và thời gian ước tính (khoảng 4,5 giây / mục theo nhịp archive.org).
- `bin/cron.php`: thời gian rảnh còn lại của phút chạy thêm `wr_run_queue()`.

## Nâng cấp lên v0.12.0

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.12.0: `bash /root/deploy-tool.sh`. Schema 11: thêm bảng `wr_jobs`, `wr_items`. File tải về nằm ở `storage/wayback/<id>/` (xóa việc là xóa thư mục).

## Thay đổi ở v0.12.0 (Khôi phục web từ Wayback)

- `app/WaybackRestore.php`: CDX `matchType=domain&filter=statuscode:200&filter=mimetype:text/html&from=<3 năm trước>&to=<thời điểm>` (đọc tiếp bằng `showResumeKey`), mỗi đường dẫn lấy bản lưu mới nhất; tải `/web/<ts>id_/<url>` qua nhịp chung `dh_wb_get()`; trang xong mới tới CSS (đọc tiếp `url()`, `@import`) rồi ảnh / JS / font. Bỏ tên miền con khác, `/wp-json/`, `/feed/`, `?utm_…`; bỏ trang có từ 2 dấu hiệu spam (`DH_SPAM_WORDS`).
- Đường dẫn file: `/a/b/` và `/a/b` → `a/b/index.html`; `/x.php` → `x.php.html` (nginx.conf có `location = /x.php`); `?query` → `index-q<mã>.html`. Link nội bộ giữ đường dẫn cũ; tiền tố `web.archive.org/web/…` được gỡ.
- WordPress: lấy nội dung trong `.entry-content` / `.post-content` / `article` / `main` / `#content`, ngày từ `article:published_time` hoặc ngày bản lưu, chuyên mục từ `rel="category"`; bỏ trang chủ, danh mục, thẻ, tác giả, phân trang.
- Cron: `wr_run_queue()` tối đa 20 giây mỗi phút.

## Nâng cấp lên v0.11.1

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.11.1 (gồm cả v0.11.0): `bash /root/deploy-tool.sh`. Không đổi cấu trúc bảng.

- Trang lô `/domains/{id}`: tiêu đề cột là link `?sort=name|verdict|created|exp|registrar|age&dir=asc|desc` (`DC_SORT_COLS`, ô trống luôn cuối; kết quả xếp theo thứ tự nhóm trong `DC_VERDICTS`).
- `/refdomains`: sắp xếp và lọc đuôi ngay trên trình duyệt (`table[data-sort-table]`, `select[data-rd-tld]` trong `public/assets/domains.js`); nút xuất gửi các tên đang hiện theo thứ tự đang xếp.

## Nâng cấp lên v0.11.0

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.11.0: `bash /root/deploy-tool.sh`. Schema 10: thêm 4 cột `ah_*` vào `dc_items`. Lần chạy cron đầu tiên sau khi cập nhật (`dc_fix_once`, đánh dấu bằng setting `dc_fix_011`): tên là đuôi tên miền chuyển sang "Không hợp lệ", tên "Có thể đăng ký" được xếp hàng check lại.

## Thay đổi ở v0.11.0

- `app/data/psl.php`: phần ICANN của Public Suffix List (bản 2025-12-28, MPL-2.0) cộng các đuôi .vn sẵn có; `dc_suffix_len()` theo đúng quy tắc PSL (đuôi thường, `*.x`, ngoại lệ `!x`); `dc_norm()` trả null khi chuỗi là chính một đuôi.
- `app/data/words.txt`: khoảng 32.500 từ tiếng Anh 3–8 chữ (từ điển en_US SCOWL / Hunspell) cho `dc_premium_hint()`.
- `dc_run()`: kết luận `available` được hỏi lại DNS (có NS -> `registered`), rồi xét `dc_premium_hint()` (-> `premium`, nằm trong nhóm "Đáng chú ý để mua").
- Nhập Ahrefs: POST `/domains/{id}/ahrefs` (file .xlsx đọc bằng ZipArchive + DOM, hoặc CSV/TSV UTF-8/UTF-16), khớp cột Target với tên trong lô; cột `ah_dr`, `ah_rd`, `ah_bl`, `ah_at`; sắp xếp `?sort=dr|ahrd`.

## Nâng cấp lên v0.10.2

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.10.2: `bash /root/deploy-tool.sh`. Không phải tải lại dữ liệu Common Crawl: trong vòng vài phút, cron tự đổi `storage/ccgraph/data/b/*.gz` sang `storage/ccgraph/data/x/*.bin` (bản ghi 16 byte: 8 byte đầu md5 của tên đảo, ref domain, hạng; xếp theo khóa, tìm kiếm nhị phân), rồi xóa bản chữ nếu không giữ file liên kết. Trong lúc đổi, trang vẫn tra được (chậm hơn).

## Nâng cấp lên v0.10.1

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.10.1: `bash /root/deploy-tool.sh`. Không đổi cấu trúc bảng.

- Trang lô `/domains/{id}`: ô **Hiển thị** (`?n=50|100|200|500|1000`, mặc định 200), nhớ trong cookie `dc_per` một năm.

## Nâng cấp lên v0.10.0

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.10.0: `bash /root/deploy-tool.sh`. Schema 9: tự thêm bảng `cc_lists` và 3 cột vào `dc_items` ở lần mở trang đầu tiên.

Sau khi cài: đăng nhập tài khoản quản trị → Cài đặt → **Mở Cài đặt dữ liệu ref domain** → **Tải và xử lý**. Cron (mỗi phút) tự chạy phần nặng; cần khoảng 18 GB trống trong lúc chạy.

## Thay đổi ở v0.10.0 (Check ref domain từ dữ liệu mở Common Crawl)

- `app/RefDomains.php`: tải 3 file web graph mức tên miền của Common Crawl (`https://data.commoncrawl.org/projects/hyperlinkgraph/<bản>/domain/<bản>-domain-{vertices,ranks,edges}.txt.gz`; tải nối tiếp bằng Range, thử lại khi đứt mạng), chia tên miền vào 2048 ô theo crc32 của tên đảo ngược, đếm số tên miền trỏ tới mỗi id bằng bộ đếm 4 byte / tên (khoảng 480 MB RAM với 120 triệu tên), đổi hạng harmonic centrality thành **điểm CC** 0–100 theo thang log. Kết quả: `storage/ccgraph/data/b/<ô>.gz` (dòng "tên đảo, id, ref domain, điểm, hạng") và `meta.json`.
- Chạy nền: `bin/cron.php` nhả khóa cron rồi gọi `cc_runner()` (khóa riêng `storage/ccgraph/run.lock`), nên các phút sau cron vẫn làm việc khác. Trạng thái ở `storage/ccgraph/state.json`; dừng giữa chừng thì chạy tiếp từ bước đã xong (`build/<bản>/done.json`).
- Xóa dữ liệu: nút ở `/settings/refdomains` hoặc `rm -rf /www/wwwroot/tool.backlinkaz.com/storage/ccgraph` (chạy trên VPS 103.195.238.177). Không ghi dữ liệu Common Crawl vào MySQL, trừ bảng nhỏ `cc_lists` và 3 cột ref domain trong `dc_items`.
- Danh sách ref domain (chỉ khi giữ file liên kết): mỗi lượt đọc file liên kết lấy cho tối đa 50 tên đang chờ (khoảng 30–60 phút), giữ tối đa 100.000 tên / tên miền, xếp theo điểm CC.
- Giới hạn: không có số backlink (dữ liệu chỉ có cặp tên miền A → B); số liệu thấp hơn Ahrefs; cập nhật theo quý.
- Thử với Common Crawl giả lập (`cfg cc_base`): đếm đúng so với tính tay (cả số > 255), file gồm nhiều khối gzip, dừng và tải nối tiếp, xóa dữ liệu.

## Nâng cấp lên v0.9.2

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.9.2: `bash /root/deploy-tool.sh`. Không đổi cấu trúc bảng.

## Thay đổi ở v0.9.2

- Thanh chọn ở trang lô `/domains/{id}` có **Xuất Excel tên đã chọn** / **CSV** (POST `/domains/{id}/export` với `ids[]`, `fmt`) và, khi đang lọc, **Xuất N tên đang xem** (POST với `scope=view`, `v`, `tld`). File tên `check-ten-mien-da-chon-…` / `check-ten-mien-dang-xem-…`, cùng cột như file xuất cả lô. Nút xuất ở đầu trang (GET) vẫn xuất cả lô.

## Nâng cấp lên v0.9.1

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.9.1: `bash /root/deploy-tool.sh`. Không đổi cấu trúc bảng.

## Thay đổi ở v0.9.1

- Ô tạo lô ở `/domain-check`: 3 cách là nút tròn có biểu tượng và màu riêng (`.dc-src-paste` xanh dương, `.dc-src-site` xanh ngọc, `.dc-src-import` tím; nút đang chọn tô đậm).
- Trang lô `/domains/{id}`: tab lọc kết quả tô màu số đếm theo nhóm (mua được xanh lá, chờ chuộc cam, sắp hết hạn vàng, spam đỏ); thêm ô **Đuôi** (`?tld=com`, `?tld=com.vn`…) liệt kê các đuôi có trong phần đang xem kèm số tên, nhiều nhất trước. Khi chọn đuôi, số trên tab lọc tính trong đuôi đó; bộ lọc được giữ khi check lại, lấy Wayback, xóa tên.
- Đuôi tính bằng phần sau dấu chấm đầu của tên miền chính (`SUBSTR(domain, INSTR(domain,'.')+1)`), nên `.vn` và `.com.vn` tách riêng.
- Placeholder ô lọc đường dẫn: `vd. /url`.

## Nâng cấp lên v0.9.0

Chạy trên VPS 103.195.238.177, sau khi đã merge pull request của v0.9.0:

```bash
bash /root/deploy-tool.sh
```

Giữ nguyên `config.php` và cơ sở dữ liệu. Schema 8: tự thêm cột vào bảng `dh_jobs` ở lần mở trang đầu tiên (không mất dữ liệu). Lô quét cũ (vd. coinmarketcap.com đã đọc 5.000 trang) bấm **Quét tiếp** để đọc thêm, 1.997 tên miền đã có giữ nguyên.

## Thay đổi ở v0.9.0 (Quét domain từ website: sitemap, lọc đường dẫn, quét tiếp)

- **Đọc sitemap trước**: lấy file sitemap khai trong robots.txt (nhận cả sitemap ở tên miền con, vd. `s3.coinmarketcap.com`, và file `.xml.gz`), không có thì thử `/sitemap.xml`, `/sitemap_index.xml`, `/wp-sitemap.xml`; đi theo sitemap con, tối đa 80 file / lô. Trang trong sitemap vào hàng chờ ngay, không phải dò từng link. File sitemap không tính vào số trang tối đa.
- **Chỉ quét / Bỏ qua đường dẫn chứa** (vd. `/currencies/, /exchanges/`): dồn lượt cho trang có giá trị. Trang chủ và sitemap luôn được đọc.
- **Bỏ qua bản dịch** (`/vi/`, `/ja/`, `/zh-tw/`, `/ar-latn/`…, cả sitemap của bản dịch): bản dịch thường trỏ link ra ngoài giống bản gốc. Tự tắt nếu trang chủ nằm trong thư mục ngôn ngữ.
- Trần số trang quét website một lô: **30.000** (trước là 5.000). Hàng chờ giữ cả trang chưa tới lượt (tối đa 150.000 trang), nên khi đủ số trang tối đa thì báo "còn N trang chưa đọc".
- **Quét tiếp** ở trang lô đã xong / đã dừng: nâng số trang tối đa, đổi bộ lọc, bật sitemap; trang đã đọc không đọc lại, tên miền đã có giữ nguyên số link.
- Lô đủ **10.000 tên miền** thì dừng quét và ghi rõ trên trang lô (trước đây bỏ qua tên mới mà không báo).
- Cron dành phần thời gian còn lại của mỗi phút cho quét website khi các hàng khác rảnh: quét nhanh khoảng gấp đôi (khoảng 2.000 trang / giờ, mỗi website vẫn chỉ hỏi 1 trang / 1,2 giây).
- Không đọc trang bị robots.txt chặn ngay từ lúc xếp hàng; bỏ phần `#…` của link để không đọc trùng.

## Nâng cấp lên v0.8.3

Giữ nguyên `config.php` và cơ sở dữ liệu; không đổi cấu trúc bảng. Đã gồm toàn bộ v0.8.2.

```bash
cd /www/wwwroot/tool.backlinkaz.com
unzip -o backlinkaz-tool-v0.8.3.zip
cp -a seotool/. .
rm -rf seotool backlinkaz-tool-v0.8.3.zip
find app bin public storage ! -name .user.ini -exec chown www:www {} +
```

Đã nối thư mục site với GitHub thì ghi lại phiên bản:

```bash
git add -A
git status
git commit -m "v0.8.3: xóa lô ở danh sách Tên miền, giới hạn 10.000 tên miền một lô"
git tag -a v0.8.3 -m "v0.8.3"
git push origin main --follow-tags
```

## Thay đổi ở v0.8.3

- Danh sách lô ở `/domain-check`: mỗi lô có nút **Xóa**; tick nhiều lô rồi bấm **Xóa lô đã chọn** (POST `/domain-check/delete`, chỉ xóa lô của chính tài khoản; xóa kèm tên miền, việc quét và hàng trang của lô). Có hộp xác nhận trước khi xóa.
- Giới hạn một lô Check tên miền tăng lên **10.000 tên miền** cho cả dán danh sách, quét domain từ website và nhập file backlink (`DC_MAX_DOMAINS`, `DH_MAX_DOMAINS`; trước là 1.000 / 5.000). 10.000 tên .com mất khoảng 3 giờ để check hết (mỗi máy chủ tra cứu khoảng 1 tên / giây).

## Nâng cấp lên v0.8.2

Giữ nguyên `config.php` và cơ sở dữ liệu; không đổi cấu trúc bảng.

```bash
cd /www/wwwroot/tool.backlinkaz.com
unzip -o backlinkaz-tool-v0.8.2.zip
cp -a seotool/. .
rm -rf seotool backlinkaz-tool-v0.8.2.zip
find app bin public storage ! -name .user.ini -exec chown www:www {} +
```

Đã nối thư mục site với GitHub thì ghi lại phiên bản:

```bash
git add -A
git status
git commit -m "v0.8.2: hiện phiên bản ở chân trang, trang Nhật ký phiên bản"
git tag -a v0.8.2 -m "v0.8.2"
git push origin main --follow-tags
```

## Thay đổi ở v0.8.2

- Chân trang mọi trang hiện phiên bản đang chạy, kèm link "Nhật ký phiên bản" (`/changelog`, cần đăng nhập) đọc từ `CHANGELOG.md`; trang đăng nhập và báo cáo khách hiện dòng phiên bản nhỏ.
- Mã nguồn có thêm `CHANGELOG.md` (nhật ký, mới nhất ở trên) và `.gitignore` (không đưa `config.php`, `storage/`, file aaPanel, file zip lên GitHub).

## Nâng cấp lên v0.8.1

Giữ nguyên `config.php` và cơ sở dữ liệu. Bản này thêm cột `visited` cho `em_items` (tự thêm ở lần mở trang đầu tiên). Đã gồm toàn bộ v0.7.0 và v0.8.0.

```bash
cd /www/wwwroot/tool.backlinkaz.com
unzip -o backlinkaz-tool-v0.8.1.zip
cp -a seotool/. .
rm -rf seotool backlinkaz-tool-v0.8.1.zip
find app bin public storage ! -name .user.ini -exec chown www:www {} +
```

## Thay đổi ở v0.8.1 (Tìm email: không bỏ sót trang có tiền tố / không có tiền tố)

- So khớp theo slug không dấu và theo **đầu từ**: đoạn cuối đường dẫn bắt đầu bằng `lien-he`, `lienhe`, `contact`, `gioi-thieu`, `about`, `ve-chung-toi`… đều khớp, có hay không có phần đuôi (`/lien-he`, `/lien-he-voi-chung-toi.html`, `/gioi-thieu-cong-ty-abc`, `/about-us`, `/contact.php`, `/lienhe24h`, `/pages/contact-us-form`). Chữ của link (vd. "Liên hệ ngay", "Về chúng tôi") cũng được tính; link ở footer được cộng điểm.
- 3 tầng chữ khóa (`EM_KEYS`): liên hệ (10) → giới thiệu / công ty (7) → hỗ trợ, chính sách, điều khoản, tuyển dụng, hệ thống cửa hàng, chi nhánh, hợp tác… (4). Tầng 4 chỉ mở khi chưa thấy email.
- Trang chủ không có link liên hệ rõ ràng: đọc **sitemap** (robots.txt, /sitemap.xml, /sitemap_index.xml, /wp-sitemap.xml, /page-sitemap.xml; tối đa 4 file, ưu tiên sitemap của page) để tìm trang liên hệ không được link.
- Trang liên hệ dẫn tiếp tới trang khác (vd. /lien-he → /lien-he-hop-tac): đi tiếp cấp 2.
- Vẫn chưa có email: thử đường dẫn quen thuộc (/lien-he, /contact, /lien-he.html, /gioi-thieu, /about…), rồi mở tối đa 3 trang **không có chữ khóa** (link ở footer, trang cấp 1).
- Mỗi website mở tối đa 7 trang có chữ khóa (trước là 4) + trang đoán + trang dự phòng. Rê chuột vào "Đã đọc N trang" để xem các trang đã đọc; file Excel có cột "Các trang đã đọc".

## Nâng cấp lên v0.8.0

Giữ nguyên `config.php` và cơ sở dữ liệu. Bản này thêm 2 bảng `em_batches`, `em_items`; tự tạo ở lần mở trang đầu tiên. Đã gồm toàn bộ v0.7.0.

```bash
cd /www/wwwroot/tool.backlinkaz.com
unzip -o backlinkaz-tool-v0.8.0.zip
cp -a seotool/. .
rm -rf seotool backlinkaz-tool-v0.8.0.zip
find app bin public storage ! -name .user.ini -exec chown www:www {} +
```

## Thay đổi ở v0.8.0

- **Search Console: ngắt kết nối.** Mỗi tài khoản Google đã kết nối có nút "Ngắt kết nối": thu hồi quyền ở phía Google (`oauth2.googleapis.com/revoke`), gỡ khỏi mọi website đang dùng, xoá token đã lưu; dữ liệu index và từ khoá đã lấy vẫn giữ. Mỗi website đã nối có thêm nút "Gỡ".
- **Tìm email website** (`/email-finder`, nhóm menu mới **Khách hàng**): nhập danh sách website; với mỗi website mở trang chủ và tối đa 4 trang liên hệ / giới thiệu tìm qua link (lien-he, contact, about, gioi-thieu, ve-chung-toi, ho-tro…), không có link thì thử `/lien-he`, `/contact`…; theo robots.txt, cách 0,7 giây mỗi trang của cùng website.
  - Lấy email từ mailto, chữ trên trang, mã HTML (`&#64;`), Cloudflare Email Protection (`data-cfemail`), dạng che "ten [at] mien [dot] com"; bỏ email rác (logo@2x.png, sentry, wixpress, example…). Email cùng tên miền website xếp trước, in đậm.
  - Lấy thêm số điện thoại Việt Nam (di động, cố định 02x, 1900 / 1800) và link Facebook / Zalo / Messenger / LinkedIn / TikTok.
  - Kết quả: Có email, Chỉ có điện thoại, Không thấy email, Không mở được (thử lại 1 lần sau 10 phút). Nút "Chép N email" (bỏ trùng). Xuất Excel 2 trang: Website (mỗi website một dòng) và Email (mỗi email một dòng, kèm trang thấy email); CSV theo website.
  - Cron chạy thêm hàng tìm email (tối đa 20 giây mỗi phút).

## Nâng cấp lên v0.7.0

Giữ nguyên `config.php` và cơ sở dữ liệu. Bản này thêm 2 bảng `dh_jobs`, `dh_pages` và vài cột cho `dc_batches`, `dc_items`; tự tạo ở lần mở trang đầu tiên.

```bash
cd /www/wwwroot/tool.backlinkaz.com
unzip -o backlinkaz-tool-v0.7.0.zip
cp -a seotool/. .
rm -rf seotool backlinkaz-tool-v0.7.0.zip
find app bin public storage ! -name .user.ini -exec chown www:www {} +
```

Nhập file backlink lớn: giới hạn tải lên của PHP (`upload_max_filesize`, `post_max_size` trong aaPanel → PHP → Cấu hình) nên từ 50M trở lên.

## Thay đổi ở v0.7.0 (Quét domain từ website, nhập file backlink, lịch sử Wayback)

- Ô tạo lô ở `/domain-check` có 3 cách: Dán danh sách, **Quét domain từ website** (`?new=site`), **Nhập file backlink** (`?new=import`). Menu Tên miền có thêm 2 mục này.
- Quét website: đọc robots.txt, đi theo link nội bộ (cả tên miền con) tới số trang tối đa (20–5.000, mặc định 500), khoảng 1 trang / giây; gom tên miền ở mọi link ra ngoài. Trang chủ chuyển sang tên miền khác thì tên đó cũng được coi là nội bộ.
- Quét Wayback: danh sách trang lấy từ CDX API của archive.org, tải bản gốc (`id_`) từng trang, gỡ link bị Wayback viết lại. archive.org chỉ cho khoảng 15 lượt / phút / IP và chặn cả giờ nếu vượt, nên mọi tiến trình dùng chung nhịp 4,2 giây (`storage/wayback-pace`); bị 429 / 503 thì cả tool dừng hỏi archive.org 10 phút rồi tự chạy tiếp.
- Bỏ qua sẵn khoảng 140 tên miền lớn chắc chắn còn sống (Google, Facebook, YouTube, Wikipedia, báo lớn…). Tối đa 5.000 tên miền một lô quét / nhập file.
- Nhập file: CSV / TSV / TXT, tự nhận UTF-16 của Ahrefs, dấu phân cách tab / phẩy / chấm phẩy; tự tìm cột "Referring page URL", "Source url", "Domain", "Site"…; đếm số link mỗi tên miền (dùng cột "Links to target", "Backlinks", "Linking pages" nếu có); bỏ tên miền ở cột "Target…" và tên được trỏ tới do người dùng nhập.
- Bảng kết quả: số link và trang đầu tiên thấy link; cột **Lịch sử Wayback** (năm đầu – năm cuối, số năm có bản lưu, tiêu đề bản lưu gần nhất, nhãn "Dấu hiệu spam" khi trang cũ có chữ cờ bạc, thuốc, người lớn…). Tên mua được tự lấy lịch sử (khoảng 8 giây một tên); tên khác bấm "Lấy lịch sử Wayback". Tab "Dấu hiệu spam"; xếp theo ngày hết hạn, số link, lâu đời nhất. Nút "Dừng quét".
- Xuất Excel / CSV thêm cột: Số link, Trang thấy link, Wayback từ / đến, Số năm có bản lưu, Tiêu đề cũ, Dấu hiệu spam.
- Cron: quét trang (tối đa 20 giây) trước, rồi check tên miền, rồi lịch sử Wayback (tối đa 15 giây).
- Lệnh đổi chủ file bỏ qua `public/.user.ini` (aaPanel khóa file này) nên không còn báo lỗi.

## Nâng cấp lên v0.6.2

Giữ nguyên `config.php` và cơ sở dữ liệu; không đổi cấu trúc bảng.

```bash
cd /www/wwwroot/tool.backlinkaz.com
unzip -o backlinkaz-tool-v0.6.2.zip
cp -a seotool/. .
rm -rf seotool backlinkaz-tool-v0.6.2.zip
find app bin public storage ! -name .user.ini -exec chown www:www {} +
```

## Thay đổi ở v0.6.2 (Check tên miền: đọc WHOIS chắc hơn)

- Không còn báo nhầm "giới hạn số lần hỏi" khi bản ghi WHOIS thật có phần điều khoản nhắc tới "rate limit", "quota"… (gặp ở .io). Chỉ coi là bị giới hạn khi máy chủ không trả bản ghi nào; câu trả lời của máy chủ được ghi kèm để dễ kiểm tra.
- Khi RDAP / WHOIS bận hoặc giới hạn, tool hỏi thêm DNS và ghi "Theo DNS: đã có người đăng ký / chưa thấy ai dùng tên này". Thử lại 3 lần vẫn không được thì kết luận theo DNS (Đã đăng ký / Có thể còn trống, không có ngày) thay vì để "Không kiểm tra được".

## Nâng cấp lên v0.6.1

Giữ nguyên `config.php` và cơ sở dữ liệu; không đổi cấu trúc bảng.

```bash
cd /www/wwwroot/tool.backlinkaz.com
unzip -o backlinkaz-tool-v0.6.1.zip
cp -a seotool/. .
rm -rf seotool backlinkaz-tool-v0.6.1.zip
find app bin public storage ! -name .user.ini -exec chown www:www {} +
```

## Thay đổi ở v0.6.1 (Check tên miền, sau lần chạy thật đầu tiên)

- Số ngày còn lại tính theo ngày lịch Việt Nam, khớp với ngày hết hạn hiện trên bảng (trước đây có tên lệch 1 ngày, ví dụ hết hạn 21/01/2027 báo 42 thay vì 43 ngày). Mốc "Sắp hết hạn" (≤ 30 ngày) dùng cùng cách tính.
- Cột kết quả bỏ các khóa thông thường của nhà đăng ký (client/server … prohibited), chỉ hiện trạng thái đáng chú ý (pending delete, redemption period, auto renew period, hold…). Rê chuột vào ô kết quả để xem trạng thái đầy đủ; file Excel/CSV vẫn có đủ.

## Nâng cấp lên v0.6.0

Giữ nguyên `config.php` và cơ sở dữ liệu. Bản này thêm 2 bảng `dc_batches`, `dc_items`; bảng tự tạo ở lần mở trang đầu tiên.

```bash
cd /www/wwwroot/tool.backlinkaz.com
unzip -o backlinkaz-tool-v0.6.0.zip
cp -a seotool/. .
rm -rf seotool backlinkaz-tool-v0.6.0.zip
find app bin public storage ! -name .user.ini -exec chown www:www {} +
```

Máy chủ cần ra được mạng ở cổng 443 (RDAP) và cổng 43 (WHOIS). Cron mỗi phút đã có từ trước lo phần check nền.

## Thay đổi ở v0.6.0 (Check tên miền hết hạn)

- Nhóm menu mới **Tên miền**, công cụ **Check tên miền hết hạn** (`/domain-check`). Mỗi tài khoản chỉ thấy lô của mình.
- Nguồn tra, đều miễn phí: RDAP (danh sách máy chủ lấy từ IANA, lưu 1 ngày), WHOIS cổng 43 khi đuôi không có RDAP (máy chủ hỏi từ whois.iana.org, lưu 30 ngày), DNS cho .vn và đuôi không công bố dữ liệu.
- Hỏi chậm, khoảng 1 tên / giây cho mỗi máy chủ để không bị chặn; máy chủ báo giới hạn thì tự thử lại sau 2, 5, 15 phút. 100 tên mất vài phút. Đang mở trang thì trang tự check, đóng trang thì cron check tiếp.
- Kết luận: Có thể đăng ký, Có thể còn trống (.vn), Sắp bị xóa, Hết hạn chờ chuộc, Đã hết hạn, Sắp hết hạn, Còn hạn, Đã đăng ký, Không kiểm tra được. Tab "Đáng chú ý để mua" gom các tên có thể mua hoặc sắp được thả.
- Mỗi dòng có link "tra tay" tới ICANN Lookup (hoặc tracuutenmien.gov.vn cho .vn).
- "Có thể đăng ký" là theo dữ liệu của nhà quản lý đuôi; tên premium hoặc bị giữ vẫn có thể bị từ chối khi đăng ký.
- Trang báo không tìm thấy lô (Check index, Check link, Tên miền) hiện trong khung ứng dụng thay vì một dòng chữ trơn.

## Nâng cấp lên v0.5.0

Giữ nguyên `config.php` và cơ sở dữ liệu; bản này không đổi cấu trúc bảng.

```bash
cd /www/wwwroot/tool.backlinkaz.com
unzip -o backlinkaz-tool-v0.5.0.zip
cp -a seotool/. .
rm -rf seotool backlinkaz-tool-v0.5.0.zip
find app bin public storage ! -name .user.ini -exec chown www:www {} +
```

`public/.user.ini` do aaPanel tạo và khoá (`chattr +i`, giữ `open_basedir`), nên lệnh đổi chủ bỏ qua file này. Đừng gỡ khoá.

## Thay đổi ở v0.5.0 (giao diện mới, chuẩn bị thương mại hoá)

- **Khung ứng dụng mới**: menu bên trái chia nhóm (Website & audit, Index & backlink, Từ khóa, Content, Báo cáo), công cụ chưa làm hiện nhãn "Sắp có"; thanh trên cùng có ô tìm kiếm (Ctrl K), nút Tạo mới, nút VI / EN (EN chưa bật), menu tài khoản; đường dẫn phân cấp và biểu tượng công cụ ở đầu mỗi trang; trên điện thoại menu thu vào nút bấm.
- **Danh mục công cụ** `app/catalog.php`: một chỗ khai báo mọi công cụ. Menu, trang Tất cả công cụ, tìm kiếm và Tổng quan đọc từ đây. Thêm công cụ mới = thêm một dòng, để `status` là `soon` tới khi xong.
- **Tổng quan** (`/`): lối vào nhanh, số liệu, website, lô check gần đây, công cụ sắp ra mắt. Danh sách website chuyển sang `/sites`.
- **Tất cả công cụ** (`/tools`): thẻ từng công cụ theo nhóm, lọc Đang dùng được / Sắp ra mắt; nút "Báo tôi khi có" ghi nhận ai đang chờ công cụ nào (quản trị viên thấy số tài khoản chờ).
- **Tìm kiếm** (`/search`): công cụ, website, lô check; không cần gõ dấu.
- **Báo cáo gửi khách** (`/reports`): mọi link báo cáo audit và lô check ở một chỗ, chép nhanh.
- Nạp index và Kế hoạch từ khóa mở từ menu: có một website thì vào thẳng, nhiều website thì hỏi chọn.
- Chuẩn bị cho tiếng Anh: chữ của menu và danh mục lấy qua `t()`, có sẵn bản `en`; khi bật chỉ cần đổi `lang()`.

## Nâng cấp lên v0.4.0

Giữ nguyên `config.php`. Cơ sở dữ liệu tự nâng cấp ở lần mở trang đầu tiên (thêm 3 bảng `lc_batches`, `lc_links`, `lc_checks`, không sửa hay xoá bảng cũ). Nên sao lưu CSDL trước trong aaPanel (Databases → Backup).

```bash
cd /www/wwwroot/tool.backlinkaz.com
unzip -o backlinkaz-tool-v0.4.0.zip
cp -a seotool/. .
rm -rf seotool backlinkaz-tool-v0.4.0.zip
find app bin public storage ! -name .user.ini -exec chown www:www {} +
```

Sau khi nâng cấp: đăng nhập tài khoản quản trị, vào Cài đặt → Cài đặt Serper, thêm API key Serper (key riêng của tool, không dùng chung với CRM). Cron `bin/cron.php` mỗi phút cần chạy để check tiếp khi đóng trang và check lại theo lịch.

## Thay đổi ở v0.4.0

- **Check index** và **Check link** trong menu, chuyển từ CRM quantri.backlinkaz.com (bản 1.74) và chạy độc lập: bảng, cấu hình, API key Serper riêng, không đọc gì từ CRM. CRM vẫn giữ nguyên hai chức năng này.
- Giữ cách check của CRM: truy vấn `site:` qua Serper, truy vấn xác nhận lần 2 (URL đích khi chuyển hướng, canonical, tên miền phụ ngôn ngữ, địa chỉ trong ngoặc kép), mở thử link (mã HTTP, chuỗi chuyển hướng, noindex, link về website khách), nhiều key Serper tự chuyển khi hết credit, sửa tay kết quả, xoá link / nhóm link, check lại theo nhóm hoặc link đã tick, mốc tự check lại (mặc định 3, 7, 14, 30 ngày), xuất Excel / CSV, link báo cáo khách `/lr/…`.
- Khác CRM: không có khách hàng / đơn hàng / dịch vụ; thay bằng ô chữ "Khách hàng". Mỗi tài khoản chỉ thấy lô của mình. Mặc định chỉ quản trị viên dùng được (tốn credit Serper của hệ thống); bật cho mọi tài khoản ở Cài đặt Serper.
- `bin/cron.php` chạy thêm hàng đợi check link, tối đa khoảng 25 giây mỗi phút khi có việc; phần còn lại dành cho quét website.
- Giờ lưu UTC như phần còn lại của tool, hiển thị và xuất file theo giờ Việt Nam.

## Nâng cấp lên v0.3.3

Giữ nguyên `config.php` và cơ sở dữ liệu; bản này không đổi cấu trúc bảng.

```bash
cd /www/wwwroot/tool.backlinkaz.com
unzip -o seotool-v0.3.3.zip
cp -a seotool/. .
rm -rf seotool seotool-v0.3.3.zip
find app bin public storage ! -name .user.ini -exec chown www:www {} +
```

## Thay đổi ở v0.3.3

- Các bảng URL (Index, Audit, Nạp index) hiện cả phần tham số sau dấu `?`. Trước đây `/compare/?ids=64` và `/compare/?ids=65` đều hiện là `/compare/`, nên nhìn như một URL lặp lại nhiều lần.

## Nâng cấp lên v0.3.2

Giữ nguyên `config.php` và cơ sở dữ liệu; bản này không đổi cấu trúc bảng.

```bash
cd /www/wwwroot/tool.backlinkaz.com
unzip -o seotool-v0.3.2.zip
cp -a seotool/. .
rm -rf seotool seotool-v0.3.2.zip
find app bin public storage ! -name .user.ini -exec chown www:www {} +
```

## Thay đổi ở v0.3.2 (quét lại không còn bị kẹt sau việc hỏi Google)

- Thấy trên brokerdossier.com ngày 23/11/2026: bấm Quét lại trong lúc công cụ đang hỏi Google về 214 URL thì tiến độ quét đứng yên nhiều phút, vì việc hỏi Google (mỗi URL mất nhiều giây) luôn được chạy trước.
- Giờ việc quét luôn chạy trước. Trong lúc website đang quét, công cụ không hỏi Google (kết quả sắp đổi và sẽ phải hỏi lại); quét xong mới hỏi.
- Mỗi lượt hỏi Google dừng sau khoảng 5 giây thay vì cố hỏi đủ 8 URL, nên mỗi lần gọi máy chủ trả về nhanh.

## Nâng cấp lên v0.3.1

Giữ nguyên `config.php` và cơ sở dữ liệu; bản này không đổi cấu trúc bảng.

```bash
cd /www/wwwroot/tool.backlinkaz.com
unzip -o seotool-v0.3.1.zip
cp -a seotool/. .
rm -rf seotool seotool-v0.3.1.zip
find app bin public storage ! -name .user.ini -exec chown www:www {} +
```

## Thay đổi ở v0.3.1 (sửa hiện tượng bấm bị chậm, đơ)

- **Nguyên nhân**: trong lúc quét hoặc hỏi Google, trang gọi máy chủ liên tục để chạy từng mẻ việc, mỗi lần vài giây tới hơn mười giây. PHP chỉ cho một yêu cầu dùng phiên đăng nhập tại một thời điểm, nên mọi cú bấm khác của cùng người dùng phải xếp hàng chờ mẻ đó xong. Bấm “Quét lại” còn chạy luôn 8 giây quét rồi mới trả trang.
- **Sửa**: mọi trang xem trả phiên đăng nhập ngay khi mở; lệnh chạy mẻ quét, gửi sitemap, hỏi lại Google và nhập file từ khóa trả phiên trước khi làm việc nặng. Bấm “Quét lại” chỉ xếp việc vào hàng đợi rồi trả trang ngay. Đo trên máy thử nghiệm: mở tab Audit trong lúc đang quét từ 6,5 giây còn dưới 0,1 giây; bấm Quét lại từ 10,9 giây còn dưới 0,1 giây.
- Danh sách sitemap và danh sách property lấy từ Google được giữ lại 5 tới 10 phút, nên tab Nạp index và màn hình Search Console không gọi Google mỗi lần mở.
- Quản trị viên thấy cảnh báo ở trang Website và Cài đặt khi cron không chạy trong 15 phút, kèm đúng lệnh cron cần thêm.

## Nâng cấp lên v0.3.0

Giữ nguyên `config.php`. Cơ sở dữ liệu tự nâng cấp ở lần mở trang đầu tiên (thêm 2 bảng và 8 cột, không xoá gì). Nên sao lưu CSDL trước trong aaPanel (Databases → Backup).

```bash
cd /www/wwwroot/tool.backlinkaz.com
unzip -o seotool-v0.3.0.zip
cp -a seotool/. .
rm -rf seotool seotool-v0.3.0.zip
find app bin public storage ! -name .user.ini -exec chown www:www {} +
```

Sau khi nâng cấp: kết quả hiện có được ghi thành lần quét đầu tiên trong Lịch sử quét, nên lần quét lại kế tiếp so sánh được ngay.

Muốn gửi sitemap từ công cụ: ở Google Cloud, vào Google Auth Platform → Data Access, thêm quyền `https://www.googleapis.com/auth/webmasters`; rồi trong công cụ mở tab Nạp index của website và bấm “Cấp quyền gửi sitemap”. Không cấp thì mọi phần khác vẫn chạy với quyền chỉ đọc.

## Thay đổi ở v0.3.0

- **Trạng thái xử lý cho từng lỗi** (tab Audit): Chưa xử lý, Đang xử lý, Đã xử lý, Không xử lý, kèm ghi chú; đặt cho cả nhóm lỗi hoặc tích từng URL. Tab Audit lọc theo trạng thái.
- **Quét lại để kiểm tra**: nút Quét lại luôn bấm được (trước đây bị khoá trong lúc công cụ hỏi Google). Sau khi quét xong, lỗi “Đã xử lý” nếu còn thì chuyển thành “Vẫn còn sau khi quét lại”, nếu hết thì được ghi là đã xác nhận. Quét lại cũng hỏi lại Google trạng thái index của mọi URL.
- **Lịch sử quét**: bảng các lần quét, trang chi tiết so với lần trước, xuất Excel (Tổng quan, Nhóm lỗi, Lỗi theo URL, URL, So với lần trước), in ra PDF, link báo cáo cho khách theo từng lần quét. Báo cáo khách có thêm bảng các lần quét và mục “Không xử lý, kèm lý do”.
- **Nạp index**: xem mục Nạp index ở bảng module. Google không có API yêu cầu index cho trang thường (Indexing API chỉ dành cho trang tuyển dụng và livestream), nên công cụ dùng hai đường chính thức: gửi sitemap qua API, và mở URL Inspection để bấm Request indexing.
- Quản trị viên đổi được giới hạn số URL của từng website ngay trên trang tổng quan (tối đa `max_urls_limit` trong `config.php`, mặc định 5000). Trang tổng quan báo khi website chạm giới hạn.
- Tiến độ hỏi Google hiển thị riêng, không còn lẫn với tiến độ quét.

## Nâng cấp lên v0.2.1

Giữ nguyên `config.php` và cơ sở dữ liệu, không đổi cấu trúc bảng:

```bash
cd /www/wwwroot/tool.backlinkaz.com
unzip -o seotool-v0.2.1.zip
cp -a seotool/. .
rm -rf seotool seotool-v0.2.1.zip
find app bin public storage ! -name .user.ini -exec chown www:www {} +
```

Sau khi nâng cấp, bấm **Quét lại** từng website để kết quả audit dùng quy tắc mới.

## Thay đổi ở v0.2.1

- Trang **Tiêu chí audit** trong menu; mỗi lỗi trong báo cáo và trang chi tiết URL có link tới tiêu chí tương ứng.
- Đối chiếu lại từng tiêu chí với tài liệu Google Search Central (23/11/2026) và sửa:
  - robots.txt: chỉ áp dụng nhóm `googlebot` nếu có, không thì nhóm `*` (trước đây gộp hai nhóm); xử lý đúng nhiều dòng User-agent liền nhau; giới hạn 500 KiB.
  - noindex: đọc thêm thẻ meta `googlebot` và X-Robots-Tag có ghi tên bot; sửa lỗi coi nhầm `max-image-preview:none` là noindex.
  - noindex, robots.txt chặn, canonical sang trang khác: mức Cao/Trung bình khi URL có trong sitemap, Thấp khi không (thường là cố ý), nên không còn kéo điểm audit xuống.
  - Link nội bộ tới trang 4xx/5xx ngoài sitemap: mức Trung bình.
  - Hạ mức: thiếu title (Cao → Trung bình), thiếu meta description, thiếu H1, nội dung dưới 300 từ (→ Thấp), vì Google không coi các mục này là yêu cầu bắt buộc.
  - Thêm: canonical dùng http trên trang https, hreflang dùng địa chỉ không đầy đủ; nhận cả microdata schema.org; đi theo tối đa 10 lần chuyển hướng như Googlebot.
  - Không báo “không có link nội bộ trỏ tới” khi website chạm giới hạn số URL, vì lúc đó chưa quét hết.
- Trang Cài đặt ghi đúng tên menu mới của Google Cloud (Google Auth Platform).

## Nâng cấp từ v0.1.0

File `config.php` và cơ sở dữ liệu giữ nguyên; gói zip không chứa `config.php`. Với bản cài trên aaPanel (mã nguồn nằm thẳng trong thư mục website):

```bash
cd /www/wwwroot/tool.backlinkaz.com
unzip -o seotool-v0.2.0.zip
cp -a seotool/. .
rm -rf seotool seotool-v0.2.0.zip
find app bin public storage ! -name .user.ini -exec chown www:www {} +
```

Không có thay đổi cấu trúc bảng. Nếu giao diện vẫn cũ, tải lại trang bằng Ctrl+F5.

## Thay đổi ở v0.2.0

- Giao diện mới: menu bên trái, thanh tỷ lệ index theo màu cho từng website, danh sách việc cần làm xếp theo mức độ, bảng URL có ô tìm kiếm, tiến độ quét cập nhật trực tiếp, dùng được trên điện thoại.
- Màn hình Search Console và trang Cài đặt (xem trên).
- Số liệu “index được” trong lúc đang quét lại chỉ tính các trang đã đọc trong lượt quét đó.
- Trang đăng ký tự ẩn khi quản trị viên tắt đăng ký.

## Trước khi mở cho người ngoài

- Đặt `allow_private_hosts` và `debug` là `false` (mặc định trong file mẫu).
- Bật HTTPS; cookie phiên tự chuyển sang chế độ chỉ gửi qua HTTPS khi `base_url` là https.
- Bản này chưa có giới hạn số lần đăng nhập sai theo IP, xác minh email và đặt lại mật khẩu. Nên tắt “Cho phép người mới tự tạo tài khoản” ở trang Cài đặt sau khi tạo các tài khoản cần thiết, cho tới khi các phần đó được bổ sung.
- Ứng dụng công khai xin quyền Search Console phải qua xét duyệt của Google khi vượt 100 người dùng.

## Đã kiểm tra gì

Bản v0.4.0: nâng cấp CSDL SQLite tạo bằng v0.3.3 (website và tài khoản cũ còn nguyên); thêm key Serper, tạo lô Check index và Check link với Serper và các trang web giả lập (200, 301, 404, 503, noindex, có / không có link về website khách); chạy hàng đợi từ trang lô và từ cron; tự chuyển key khi hết credit; sửa tay kết quả, đánh dấu hàng loạt, check lại theo nhóm, đổi kiểu check, xoá link; link báo cáo khách và file Excel / CSV; tài khoản không phải quản trị bị chặn cho tới khi được bật, và không mở được lô của người khác; giao diện ở chiều rộng máy tính và điện thoại; các trang audit cũ vẫn mở bình thường. Chưa chạy với Serper thật và MySQL thật trên máy thử nghiệm.


Chạy thử trên máy thử nghiệm với SQLite và một website WordPress cục bộ: đăng ký, thêm site, quét 79 URL, audit, nhập từ khóa từ file UTF-16, link báo cáo, người dùng khác không xem được site của nhau, bộ chặn truy cập mạng nội bộ, quy tắc robots.txt. Bản v0.2.0: mọi màn hình ở chiều rộng máy tính và điện thoại, lưu cài đặt (secret lưu ở dạng mã hoá), chuyển hướng sang trang đăng nhập Google với đúng tham số, tiến độ quét, quyền quản trị. Chưa chạy với Google thật vì chưa có khoá; MySQL không có trên máy thử nghiệm.

# Nhật ký phiên bản: BacklinkAZ SEO Tool (tool.backlinkaz.com)

Mỗi phiên bản là một commit có tag `vX.Y.Z` trên GitHub. Cách cài từng bản: xem mục "Nâng cấp lên …" trong README.md.

## v0.4.0 (09/12/2026)

- Thêm **Check index** và **Check link** (chuyển từ CRM quantri.backlinkaz.com 1.74, chạy độc lập).
- Cài đặt Serper (API key mã hoá), báo cáo khách cho lô link (`/lr/{mã}`).
- Cron chạy thêm hàng đợi check link. Schema 3.

## v0.3.3 (trước 09/12/2026)

- Bảng URL hiện cả tham số sau dấu `?`.
- Bản nền: audit onpage, quét website, Search Console (chỉ đọc), nạp index, kế hoạch từ khóa, báo cáo gửi khách.

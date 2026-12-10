#!/bin/bash
# Cập nhật tool.backlinkaz.com từ GitHub (repo phantai-tony/backlinkaz-seo-tool).
# Chép file này vào /root/deploy-tool.sh trên VPS 103.195.238.177, rồi mỗi lần có bản mới chạy:
#   bash /root/deploy-tool.sh            -> cài bản có tag vX.Y.Z mới nhất
#   bash /root/deploy-tool.sh v0.8.2     -> cài (hoặc quay lại) đúng bản v0.8.2
# Không đụng tới config.php, storage/, public/.user.ini (nằm ngoài Git).
set -euo pipefail
cd /www/wwwroot/tool.backlinkaz.com
git fetch origin --tags --quiet
TAG="${1:-$(git tag -l 'v*' --sort=-v:refname | head -1)}"
CUR="$(git describe --tags --exact-match 2>/dev/null || git rev-parse --short HEAD)"
echo "Đang chạy: $CUR  ->  sẽ cài: $TAG"
if [ "$CUR" = "$TAG" ]; then echo "Đã ở bản mới nhất, không cần cài."; exit 0; fi
if [ -n "$(git status --porcelain)" ]; then
  echo "Có file trên server khác với GitHub (bị sửa tay?):"; git status --short
  echo "DỪNG, không cài. Gửi danh sách trên cho Claude xem."; exit 1
fi
git reset --hard "$TAG" --quiet
find app bin public storage ! -name .user.ini -exec chown www:www {} +
echo "$(date '+%F %T')  $CUR -> $TAG" >> /root/deploy-tool.log
echo "Xong: đã cài $TAG. Mở tool kiểm tra chân trang."

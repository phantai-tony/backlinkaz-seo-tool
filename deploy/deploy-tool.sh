#!/bin/bash
# Cập nhật tool.backlinkaz.com từ GitHub (repo phantai-tony/backlinkaz-seo-tool).
# Đặt ở /root/deploy-tool.sh trên VPS 116.118.2.13 (trước 17/12/2026: VPS 103.195.238.177). Mỗi lần có bản mới chạy:
#   bash /root/deploy-tool.sh            -> cài bản vX.Y.Z mới nhất
#   bash /root/deploy-tool.sh v0.8.2     -> cài (hoặc quay lại) đúng bản v0.8.2
# Lần đầu chạy: tự nối thư mục site với GitHub. Không đụng tới config.php, storage/,
# public/.user.ini (nằm ngoài Git). Commit phiên bản (tiêu đề "vX.Y.Z: …") chưa có tag
# thì tự gắn tag và đẩy tag lên GitHub bằng deploy key của server.
set -euo pipefail
SITE="${SITE:-/www/wwwroot/tool.backlinkaz.com}"
REMOTE="${REMOTE:-git@github-seotool:phantai-tony/backlinkaz-seo-tool.git}"
cd "$SITE"
git config --global --get-all safe.directory 2>/dev/null | grep -qxF "$SITE" || git config --global --add safe.directory "$SITE"
FIRST=""
if [ ! -d .git ]; then git init -q; git symbolic-ref HEAD refs/heads/main; FIRST=1; fi
git remote get-url origin >/dev/null 2>&1 || git remote add origin "$REMOTE"
git fetch origin --tags --quiet
git rev-parse -q --verify HEAD >/dev/null || FIRST=1
# Gắn tag cho commit phiên bản chưa có tag
NEW=0
while read -r sha subj; do
  v="${subj%%:*}"
  if [[ "$v" =~ ^v[0-9]+\.[0-9]+\.[0-9]+$ ]] && ! git rev-parse -q --verify "refs/tags/$v" >/dev/null; then
    git -c user.name=BacklinkAZ -c user.email=backlinkaz@gmail.com tag -a "$v" "$sha" -m "$v"; NEW=1; echo "Gắn tag $v"
  fi
done < <(git log origin/main --format='%H %s')
[ "$NEW" = 1 ] && { git push origin --tags --quiet || echo "Chưa đẩy được tag lên GitHub (không ảnh hưởng việc cài)."; }
TAG="${1:-$(git tag -l 'v*' --sort=-v:refname | head -1)}"
git rev-parse -q --verify "refs/tags/$TAG" >/dev/null || { echo "Không có bản $TAG trên GitHub."; exit 1; }
if [ -n "$FIRST" ]; then
  CUR="(lần đầu nối GitHub)"
else
  CUR="$(git describe --tags --exact-match 2>/dev/null || git rev-parse --short HEAD)"
  if [ "$CUR" = "$TAG" ]; then echo "Đang chạy $TAG: đã là bản mới nhất, không cần cài."; exit 0; fi
  if [ -n "$(git status --porcelain)" ]; then
    echo "Có file trên server khác với bản $CUR (bị sửa tay?):"; git status --short
    echo "DỪNG, không cài. Gửi danh sách trên cho Claude xem."; exit 1
  fi
fi
echo "Đang chạy: $CUR  ->  cài: $TAG"
git reset --hard "$TAG" --quiet
if id www >/dev/null 2>&1; then find app bin public storage ! -name .user.ini -exec chown www:www {} + 2>/dev/null || true; fi
echo "$(date '+%F %T')  $CUR -> $TAG" >> "${LOG:-/root/deploy-tool.log}"
echo "Xong: đã cài $TAG. Mở tool kiểm tra chân trang."

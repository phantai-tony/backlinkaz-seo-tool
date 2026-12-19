@echo off
chcp 65001 >nul
rem BacklinkAZ: cài máy quét ở nhà (Google ADS → Quét nhiều đối thủ). Chạy bằng cách nhấp đúp, không cần quyền quản trị.
cd /d "%~dp0"
where node >nul 2>nul
if errorlevel 1 (
  echo Chưa có Node.js. Tải bản LTS tại https://nodejs.org , cài xong mở lại file này.
  pause
  exit /b 1
)
for /f "tokens=1 delims=." %%v in ('node -p "process.versions.node"') do set NODEMAJOR=%%v
if %NODEMAJOR% LSS 22 (
  echo Node.js quá cũ, cần bản 22 trở lên. Tải bản LTS tại https://nodejs.org
  pause
  exit /b 1
)
node "%~dp0bz-agent.mjs" --setup
if errorlevel 1 (
  pause
  exit /b 1
)
schtasks /Create /F /TN "BacklinkAZ Quet Ads" /SC ONLOGON /TR "wscript.exe \"%~dp0chay-an.vbs\"" >nul
if errorlevel 1 (
  echo Không tạo được lệnh tự chạy khi đăng nhập Windows.
  pause
  exit /b 1
)
wscript.exe "%~dp0chay-an.vbs"
echo.
echo Xong. Máy quét đang chạy ngầm và sẽ tự chạy mỗi khi đăng nhập Windows.
echo Nhật ký: %LOCALAPPDATA%\BacklinkAZ-Agent\agent.log
echo Đừng xóa hay di chuyển thư mục này: %~dp0
pause

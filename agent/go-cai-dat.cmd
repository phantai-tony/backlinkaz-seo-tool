@echo off
chcp 65001 >nul
rem BacklinkAZ: gỡ máy quét ở nhà (xóa lệnh tự chạy, tắt chương trình). Không xóa thư mục này.
schtasks /Delete /F /TN "BacklinkAZ Quet Ads" >nul 2>nul
del "%APPDATA%\Microsoft\Windows\Start Menu\Programs\Startup\BacklinkAZ-Agent.vbs" >nul 2>nul
for /f %%p in ('type "%LOCALAPPDATA%\BacklinkAZ-Agent\agent.pid" 2^>nul') do taskkill /PID %%p /T /F >nul 2>nul
echo Đã gỡ lệnh tự chạy và tắt máy quét. Có thể xóa thư mục này và thư mục %LOCALAPPDATA%\BacklinkAZ-Agent
echo Nhớ thu hồi khóa máy ở Google ADS → Máy ở nhà trên tool.
pause

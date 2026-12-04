# Bench HTTP presisi memakai curl.exe (bukan Invoke-WebRequest yang lambat ~2s/call).
$ErrorActionPreference = 'Continue'
$u = 'http://127.0.0.1:8000'

function Curl-Timed($url, $method = 'GET', $bodyFile = $null) {
    $args = @('-s','-o','NUL','-w','%{http_code} %{time_total}','--max-time','120')
    if ($method -eq 'POST') { $args += @('-X','POST','-H','Content-Type: application/json','--data-binary',"@$bodyFile") }
    $args += $url
    $out = & curl.exe @args 2>$null
    $parts = "$out" -split ' '
    return [pscustomobject]@{ status = $parts[0]; totalMs = [math]::Round([double]$parts[1] * 1000) }
}

Write-Host '===== 4. API PAGE-LOAD ENDPOINTS (1st vs 2nd) ====='
foreach ($path in 'prize','wilayah','coordinator','scramble') {
    $a = Curl-Timed "$u/api/get-data/$path"
    $b = Curl-Timed "$u/api/get-data/$path"
    Write-Host ("GET /api/get-data/{0,-12}: 1st {1,6} ms (HTTP {2}) | 2nd {3,6} ms (HTTP {4})" -f $path, $a.totalMs, $a.status, $b.totalMs, $b.status)
}

Write-Host ''
Write-Host '===== WARMUP (koneksi DB + plan SP getWinner) ====='
$a = Curl-Timed "$u/api/get-data/warmup"
$b = Curl-Timed "$u/api/get-data/warmup"
Write-Host ("GET /api/get-data/warmup   : 1st {0,6} ms | 2nd {1,6} ms" -f $a.totalMs, $b.totalMs)

Write-Host ''
Write-Host '===== 5. STATIC ASSET ====='
$bg = Curl-Timed "$u/build/assets/bg%20undian-2f68f38b.webp"
$mp3 = Curl-Timed "$u/audio/drum-roll-loop-undian.mp3"
$js = Curl-Timed "$u/build/assets/app-5215b9d9.js"
$css = Curl-Timed "$u/build/assets/app-fd772226.css"
Write-Host ("background webp (237 KB)   : {0,6} ms (HTTP {1})" -f $bg.totalMs, $bg.status)
Write-Host ("music mp3 (91 KB)          : {0,6} ms (HTTP {1})" -f $mp3.totalMs, $mp3.status)
Write-Host ("app.js (217 KB)            : {0,6} ms (HTTP {1})" -f $js.totalMs, $js.status)
Write-Host ("app.css (25 KB)            : {0,6} ms (HTTP {1})" -f $css.totalMs, $css.status)

Write-Host ''
Write-Host '===== 6. SIMULASI TOMBOL START (POST /api/draw/pick, is_demo=true) ====='
# Ambil 1 prize id dan 1 nama samsat dari API.
$prizeRaw = (& curl.exe -s "$u/api/get-data/prize") -join ''
$wRaw = (& curl.exe -s "$u/api/get-data/wilayah") -join ''
$prizeId = ([System.Text.RegularExpressions.Regex]::Match($prizeRaw, '"id":(\d+)')).Groups[1].Value
$samsat = ([System.Text.RegularExpressions.Regex]::Match($wRaw, '"samsat":\["([^"]+)"')).Groups[1].Value
Write-Host ("data uji: prize_id={0}, samsat='{1}'" -f $prizeId, $samsat)

$tmp = Join-Path $env:TEMP 'pick-body.json'
# Tulis JSON tanpa BOM: BOM dari Set-Content merusak json_decode Laravel.
$json = @{ prize_ids = @([int]$prizeId); samsats = @($samsat); per_samsat = 1; is_demo = $true } | ConvertTo-Json -Depth 3
[System.IO.File]::WriteAllText($tmp, $json, (New-Object System.Text.UTF8Encoding($false)))

for ($i = 1; $i -le 3; $i++) {
    # -H Accept: application/json -> error validasi kembali sebagai 422 JSON, bukan redirect 302.
    $args = @('-s','-o','NUL','-w','%{http_code} %{time_total}','--max-time','120','-H','Accept: application/json','-H','Content-Type: application/json','--data-binary',"@$tmp")
    $out = & curl.exe @args "$u/api/draw/pick" 2>$null
    $parts = "$out" -split ' '
    $label = switch ($i) { 1 {'START pertama (demo)'} 2 {'START kedua   (demo)'} 3 {'START ketiga  (demo)'} }
    Write-Host ("{0}: {1,6} ms (HTTP {2})" -f $label, [math]::Round([double]$parts[1]*1000), $parts[0])
}

Write-Host ''
Write-Host '===== 7. DRAW RECENT ====='
$r = Curl-Timed "$u/api/draw/recent?is_global=0&quantity=1&prize_id=$prizeId"
Write-Host ("GET /api/draw/recent       : {0,6} ms (HTTP {1})" -f $r.totalMs, $r.status)

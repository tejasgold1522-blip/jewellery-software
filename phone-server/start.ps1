# Starts the phone sync on port 8010 as a program of its own, so closing whatever asked for it doesn't stop it.
param([Parameter(Mandatory)][string]$Php)
$ErrorActionPreference = 'Stop'
$app = Split-Path $PSScriptRoot -Parent
$log = Join-Path $app 'storage\logs\phone-server.log'
$cmd = "cmd.exe /d /s /c `"`"$Php`" -d post_max_size=24M -d memory_limit=256M -S 0.0.0.0:8010 -t phone-server phone-server/router.php > `"$log`" 2>&1`""
$hidden = New-CimInstance -ClassName Win32_ProcessStartup -ClientOnly -Property @{ ShowWindow = [uint16]0 }
$r = Invoke-CimMethod -ClassName Win32_Process -MethodName Create -Arguments @{ CommandLine = $cmd; CurrentDirectory = $app; ProcessStartupInformation = $hidden }
exit [int]$r.ReturnValue

param(
 [string]$ClientRepository='E:\xampp\htdocs\decor-office\decor-office',
 [string]$ServerImage='decor-office-license-server-app:local',
 [string]$ClientImage='decor-office-test:local',
 [string]$MySqlImage='mysql:8.4'
)
Set-StrictMode -Version Latest
$ErrorActionPreference='Stop'
$serverRepository=(Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$clientRepository=(Resolve-Path $ClientRepository).Path
$id=[Guid]::NewGuid().ToString('N')
$temp=Join-Path ([IO.Path]::GetTempPath()) "decor-license-e2e-$id"
$db="decor-license-e2e-db-$id"
$network="decor-license-e2e-net-$id"
$password="e2e-$id"

function Invoke-Container([string[]]$a){& docker.exe @a;if($LASTEXITCODE -ne 0){throw "Isolated Docker command failed ($LASTEXITCODE)."}}
function Make-Directory([string]$p){New-Item -ItemType Directory -Force -Path $p|Out-Null}
function Mounts([string]$repo,[string]$storage,[string]$cache){@('--mount',"type=bind,source=$repo,target=/var/www/html,readonly",'--mount',"type=bind,source=$temp,target=/e2e",'--mount',"type=bind,source=$storage,target=/var/www/html/storage",'--mount',"type=bind,source=$cache,target=/var/www/html/bootstrap/cache")}
function ClientArgs([string]$name,[string]$hardware){
 $storage=Join-Path $temp "client-$name-storage";$cache=Join-Path $temp "client-$name-cache"
 foreach($p in @($storage,$cache,(Join-Path $storage 'app\license'),(Join-Path $storage 'framework\cache\data'),(Join-Path $storage 'framework\sessions'),(Join-Path $storage 'framework\views'),(Join-Path $storage 'logs'))){Make-Directory $p}
 New-Item -ItemType File -Force -Path (Join-Path $temp "client-$name.sqlite")|Out-Null
 @('run','--rm','--network','none','--entrypoint','php','-w','/var/www/html','-e','APP_ENV=testing','-e','APP_DEBUG=false','-e','APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=','-e','DB_CONNECTION=sqlite','-e',"DB_DATABASE=/e2e/client-$name.sqlite",'-e','CACHE_STORE=array','-e','SESSION_DRIVER=array','-e','QUEUE_CONNECTION=sync','-e','MAIL_MAILER=array','-e','FILESYSTEM_DISK=local','-e','LICENSE_DISK=license','-e','LICENSE_DATA_PATH=/var/www/html/storage/app/license','-e',"LICENSE_HARDWARE_IDENTITY_FILE=/e2e/$hardware",'-e',"LICENSE_OFFLINE_SERVER_PUBLIC_KEY=$encryptionPublicKey")+(Mounts $clientRepository $storage $cache)+@($ClientImage)
}
function Request([string]$name,[string]$type,[string]$hardware){$a=ClientArgs $name $hardware;Invoke-Container ($a+@('artisan','migrate','--force'));Invoke-Container ($a+@('/e2e/generate-request.php',$type,"/e2e/request-$name.doreq"))}

Make-Directory $temp
foreach($p in @('keys','server-cache','server-artifacts','server-storage\app\private','server-storage\framework\cache\data','server-storage\framework\sessions','server-storage\framework\testing','server-storage\framework\views','server-storage\logs')){Make-Directory (Join-Path $temp $p)}
$generator=@'
<?php
require '/var/www/html/vendor/autoload.php';
$app=require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$service=$app->make(App\Services\Licensing\LicenseActivationRequestService::class);
file_put_contents($argv[2],$service->encode($service->generate($argv[1])));
'@
[IO.File]::WriteAllText((Join-Path $temp 'generate-request.php'),$generator,[Text.UTF8Encoding]::new($false))
$same=[ordered]@{schema_version=1;provider='host-php';provider_version='1.0';platform='linux';components=[ordered]@{product_uuid=('a'*64);board_serial=('b'*64);bios_serial=('c'*64);system_disk_serial=('d'*64);machine_id=('e'*64)}}|ConvertTo-Json -Depth 5
$different=[ordered]@{schema_version=1;provider='host-php';provider_version='1.0';platform='linux';components=[ordered]@{product_uuid=('f'*64);board_serial=('1'*64);bios_serial=('2'*64);system_disk_serial=('3'*64);machine_id=('4'*64)}}|ConvertTo-Json -Depth 5
[IO.File]::WriteAllText((Join-Path $temp 'hardware-same.json'),$same,[Text.UTF8Encoding]::new($false))
[IO.File]::WriteAllText((Join-Path $temp 'hardware-different.json'),$different,[Text.UTF8Encoding]::new($false))

try{
 Invoke-Container @('network','create',$network)
 Invoke-Container @('run','-d','--name',$db,'--network',$network,'--tmpfs','/var/lib/mysql:rw,noexec,nosuid,size=1073741824','-e',"MYSQL_ROOT_PASSWORD=$password",'-e','MYSQL_DATABASE=decor_license_server_testing','-e','MYSQL_USER=decor_e2e','-e',"MYSQL_PASSWORD=$password",$MySqlImage,'--character-set-server=utf8mb4','--collation-server=utf8mb4_unicode_ci')
 $ready=$false
 foreach($attempt in 1..60){& docker.exe exec -e "MYSQL_PWD=$password" $db mysqladmin ping -h 127.0.0.1 -u root --silent 2>$null;if($LASTEXITCODE -eq 0){$ready=$true;break};Start-Sleep 2}
 if(-not $ready){throw 'Isolated MySQL did not become healthy.'}
 $ss=Join-Path $temp 'server-storage';$sc=Join-Path $temp 'server-cache';$sm=Mounts $serverRepository $ss $sc
 $keys=@('-e','APP_ENV=testing','-e','APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=','-e','LICENSE_ENCRYPTION_PRIVATE_KEY_PATH=/e2e/keys/encryption-private.key','-e','LICENSE_ENCRYPTION_PUBLIC_KEY_PATH=/e2e/keys/encryption-public.key','-e','LICENSE_PRIVATE_KEY_PATH=/e2e/keys/signing-private.key','-e','LICENSE_PUBLIC_KEY_PATH=/e2e/keys/signing-public.key')
 foreach($command in @('license:generate-encryption-key','license:generate-signing-key')){Invoke-Container (@('run','--rm','--network','none','--entrypoint','php','-w','/var/www/html')+$keys+$sm+@($ServerImage,'artisan',$command))}
 $encryptionPublicKey=[IO.File]::ReadAllText((Join-Path $temp 'keys\encryption-public.key')).Trim()
 $signingPublicKey=[IO.File]::ReadAllText((Join-Path $temp 'keys\signing-public.key')).Trim()
 Request 'a' 'new_activation' 'hardware-same.json'
 Request 'b' 'same_device_recovery' 'hardware-same.json'
 Request 'c' 'same_device_recovery' 'hardware-different.json'
 $se=@('-e','APP_ENV=testing','-e','APP_DEBUG=false','-e','APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=','-e','DB_CONNECTION=mysql','-e',"DB_HOST=$db",'-e','DB_PORT=3306','-e','DB_DATABASE=decor_license_server_testing','-e','DB_USERNAME=decor_e2e','-e',"DB_PASSWORD=$password",'-e','CACHE_STORE=array','-e','SESSION_DRIVER=array','-e','QUEUE_CONNECTION=sync','-e','MAIL_MAILER=array','-e','LICENSE_ENCRYPTION_PRIVATE_KEY_PATH=/e2e/keys/encryption-private.key','-e','LICENSE_ENCRYPTION_PUBLIC_KEY_PATH=/e2e/keys/encryption-public.key','-e','LICENSE_PRIVATE_KEY_PATH=/e2e/keys/signing-private.key','-e','LICENSE_PUBLIC_KEY_PATH=/e2e/keys/signing-public.key','-e','CROSS_REPO_REQUEST_A=/e2e/request-a.doreq','-e','CROSS_REPO_REQUEST_B=/e2e/request-b.doreq','-e','CROSS_REPO_REQUEST_C=/e2e/request-c.doreq','-e','CROSS_REPO_ARTIFACT_B1=/e2e/artifact-b-r1.dolic','-e','CROSS_REPO_ARTIFACT_B2=/e2e/artifact-b-r2.dolic','-e','CROSS_REPO_SERVER_PROOF=/e2e/server-proof.json','-e','CROSS_REPO_SERVER_STORAGE=/e2e/server-artifacts','-e','CROSS_REPO_RAW_SENTINEL=RAW-E2E-SERIAL')
 Invoke-Container (@('run','--rm','--network',$network,'--entrypoint','php','-w','/var/www/html')+$se+$sm+@($ServerImage,'artisan','test','tests/E2E/CrossRepositoryLicenseRecoveryE2ETest.php'))
 $bs=Join-Path $temp 'client-b-storage';$bc=Join-Path $temp 'client-b-import-cache';Make-Directory $bc;New-Item -ItemType File -Force -Path (Join-Path $temp 'client-b-import.sqlite')|Out-Null
 $ce=@('-e','APP_ENV=testing','-e','APP_DEBUG=false','-e','APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=','-e','DB_CONNECTION=sqlite','-e','DB_DATABASE=/e2e/client-b-import.sqlite','-e','CACHE_STORE=array','-e','SESSION_DRIVER=array','-e','QUEUE_CONNECTION=sync','-e','MAIL_MAILER=array','-e','FILESYSTEM_DISK=local','-e','LICENSE_DISK=license','-e','LICENSE_DATA_PATH=/var/www/html/storage/app/license','-e',"LICENSE_PUBLIC_KEY=$signingPublicKey",'-e','CROSS_REPO_ARTIFACT_B1=/e2e/artifact-b-r1.dolic','-e','CROSS_REPO_ARTIFACT_B2=/e2e/artifact-b-r2.dolic','-e','CROSS_REPO_CLIENT_PROOF=/e2e/client-proof.json')
 Invoke-Container (@('run','--rm','--network','none','--entrypoint','php','-w','/var/www/html')+$ce+(Mounts $clientRepository $bs $bc)+@($ClientImage,'artisan','test','tests/E2E/CrossRepositoryArtifactImportE2ETest.php'))
 [ordered]@{isolated=$true;mysql=$MySqlImage;storage='temporary bind mounts only; no named Docker volumes';server=(Get-Content -Raw (Join-Path $temp 'server-proof.json')|ConvertFrom-Json);client=(Get-Content -Raw (Join-Path $temp 'client-proof.json')|ConvertFrom-Json)}|ConvertTo-Json -Depth 8
}finally{
 & docker.exe rm -f $db 2>$null|Out-Null
 & docker.exe network rm $network 2>$null|Out-Null
 if(Test-Path $temp){$resolved=(Resolve-Path $temp).Path;$parent=[IO.Path]::GetFullPath([IO.Path]::GetTempPath()).TrimEnd('\')+'\';if(-not $resolved.StartsWith($parent,[StringComparison]::OrdinalIgnoreCase)-or -not (Split-Path $resolved -Leaf).StartsWith('decor-license-e2e-',[StringComparison]::Ordinal)){throw "Refusing to remove $resolved"};Remove-Item -LiteralPath $resolved -Recurse -Force}
}

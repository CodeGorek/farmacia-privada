param(
    [Parameter(Mandatory=$true)]
    [string]$IpPublica,

    [Parameter(Mandatory=$false)]
    [string]$RutaPem = "C:\Users\Kriss\OneDrive\Documentos\poroyecto integrado\farmacia-privada-key.pem"
)

$ErrorActionPreference = "Stop"
$ProjectDir = Resolve-Path "$PSScriptRoot\.."
$TarFile = Join-Path $env:TEMP "farmacia-privada-deploy.tar.gz"
$TmpPem  = Join-Path $env:TEMP ("farmacia-aws-" + [guid]::NewGuid().ToString("N") + ".pem")

try {
    Copy-Item $RutaPem $TmpPem -Force
    icacls $TmpPem /inheritance:r /grant:r "$(whoami):(F)" | Out-Null

    Write-Host "1. Empaquetando proyecto Laravel 11 desde $ProjectDir..." -ForegroundColor Cyan
    Set-Location $ProjectDir
    tar -czf $TarFile `
        --exclude="vendor" `
        --exclude="node_modules" `
        --exclude=".git" `
        --exclude=".env" `
        --exclude="composer.lock" `
        --exclude="database/database.sqlite" `
        --exclude="storage/app/backups" `
        --exclude="storage/logs/*" `
        --exclude="storage/framework/sessions/*" `
        --exclude="storage/framework/views/*" `
        --exclude="storage/framework/cache/data/*" `
        .

    Write-Host "2. Subiendo paquete a AWS EC2 (ubuntu@$IpPublica)..." -ForegroundColor Cyan
    scp -i "$TmpPem" -o StrictHostKeyChecking=no "$TarFile" "ubuntu@${IpPublica}:/tmp/farmacia-privada.tar.gz"

    Write-Host "3. Sincronizando código, migraciones y permisos en AWS EC2..." -ForegroundColor Cyan
    $RemoteScript = @'
set -e
sudo mkdir -p /var/www/farmacia-privada
sudo tar -xzf /tmp/farmacia-privada.tar.gz -C /var/www/farmacia-privada
rm -f /tmp/farmacia-privada.tar.gz
cd /var/www/farmacia-privada

sudo chown -R ubuntu:www-data /var/www/farmacia-privada
composer config audit.block-insecure false

if [ ! -d vendor ]; then
    composer update --optimize-autoloader --no-dev --ignore-platform-req=ext-mongodb --no-interaction
else
    composer dump-autoload --optimize --no-interaction
fi

if [ ! -f .env ]; then
    cp .env.example .env
    sed -i 's/^DB_CONNECTION=.*/DB_CONNECTION=sqlite/g' .env
    sed -i 's/^DB_DATABASE=farmacia/# DB_DATABASE=farmacia/g' .env
    php artisan key:generate --force
fi

if grep -q "^APP_TIMEZONE=" .env; then
    sed -i 's|^APP_TIMEZONE=.*|APP_TIMEZONE=America/Santiago|' .env
else
    echo "APP_TIMEZONE=America/Santiago" >> .env
fi

if [ ! -f database/database.sqlite ]; then
    touch database/database.sqlite
    php artisan migrate:fresh --seed --force
else
    php artisan migrate --force
fi

php artisan optimize:clear
php artisan view:cache

sudo mkdir -p /var/www/farmacia-privada/storage/app/backups
sudo chown -R www-data:www-data /var/www/farmacia-privada/storage /var/www/farmacia-privada/bootstrap/cache /var/www/farmacia-privada/database
sudo chmod -R 775 /var/www/farmacia-privada/storage /var/www/farmacia-privada/bootstrap/cache /var/www/farmacia-privada/database
sudo systemctl restart php8.3-fpm nginx
echo "DESPLIEGUE Y HARDENING COMPLETADO EN AWS!"
'@ -replace "`r", ""

    ssh -i "$TmpPem" -o StrictHostKeyChecking=no "ubuntu@${IpPublica}" $RemoteScript
    Write-Host "¡Listo! Tu sistema ya está actualizado en: http://$IpPublica" -ForegroundColor Green
} finally {
    if (Test-Path $TmpPem)  { Remove-Item $TmpPem -Force }
    if (Test-Path $TarFile) { Remove-Item $TarFile -Force }
}

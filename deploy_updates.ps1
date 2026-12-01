Write-Host "1. Zipping updated folders..."
Compress-Archive -Path "app", "public", "resources", "routes", "database" -DestinationPath "update.zip" -Force

Write-Host "2. Uploading to server..."
scp -P 65002 update.zip u981163816@145.79.20.21:~/domains/mrsudani.com/public_html/

Write-Host "3. Extracting on server..."
ssh -p 65002 u981163816@145.79.20.21 "cd domains/mrsudani.com/public_html && unzip -o update.zip && rm update.zip"

Write-Host "4. Syncing assets..."
ssh -p 65002 u981163816@145.79.20.21 "cd domains/mrsudani.com/public_html && rm -rf assets && cp -r public/assets assets"

Write-Host "5. Syncing to pharma_saas..."
ssh -p 65002 u981163816@145.79.20.21 "cp -r domains/mrsudani.com/public_html/app/* domains/mrsudani.com/pharma_saas/app/ && cp -r domains/mrsudani.com/public_html/resources/* domains/mrsudani.com/pharma_saas/resources/ && cp -r domains/mrsudani.com/public_html/routes/* domains/mrsudani.com/pharma_saas/routes/ && mkdir -p domains/mrsudani.com/pharma_saas/database/migrations && cp -r domains/mrsudani.com/public_html/database/migrations/* domains/mrsudani.com/pharma_saas/database/migrations/ && cp domains/mrsudani.com/public_html/public/run_migrations.php domains/mrsudani.com/pharma_saas/run_migrations.php"

Write-Host "6. Running Migrations..."
ssh -p 65002 u981163816@145.79.20.21 "cd domains/mrsudani.com/pharma_saas && php run_migrations.php"

Write-Host "Deployment Complete!"

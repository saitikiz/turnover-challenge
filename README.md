# Turnover Challenge

BetConstruct casino ve spor çevrimlerini toplar. Etkinlikleri ve ödülleri yönetim panelinden düzenleyebilir, sıralamayı `/challenge` sayfasında yayınlayabilirsin.

## 1. cPanel'i hazırla

Örneklerde `CPANEL_KULLANICI_ADI` yerine cPanel'e giriş yaptığın kullanıcı adını yaz. Projeyi farklı bir klasöre yüklediysen komutlardaki `www` kısmını da değiştir. Proje kökü, `artisan` dosyasının bulunduğu klasördür.

- **MultiPHP Manager** üzerinden alan adı için PHP **8.3** seç.
- Projeyi `/home/CPANEL_KULLANICI_ADI/www` klasörüne yükle. Alan adının **Document Root** değerini `/home/CPANEL_KULLANICI_ADI/www/public` olarak ayarla.
- `www` zaten herkese açık `public_html` klasörüne bağlıysa projeyi `/home/CPANEL_KULLANICI_ADI/turnover` gibi ayrı bir klasöre kur. Alan adını bu klasörün `public` dizinine yönlendir ve cron dahil tüm komutlarda `www` yerine `turnover` kullan.
- **MySQL Databases** bölümünde boş bir veritabanı ve kullanıcı oluştur. Kullanıcıyı bu veritabanına tüm yetkilerle ekle. Kurulumda `CREATE VIEW` yetkisi de kullanılır.
- `storage` ve `bootstrap/cache` klasörlerinin PHP tarafından yazılabilir olduğundan emin ol.

## 2. Composer paketlerini kur

**cPanel → Terminal** bölümünde aşağıdaki komutları çalıştır. Kalan terminal adımlarını da aynı klasörde uygula.

```bash
cd /home/CPANEL_KULLANICI_ADI/www
/opt/cpanel/ea-php83/root/usr/bin/php /opt/cpanel/composer/bin/composer install --no-dev --optimize-autoloader
cp -n .env.example .env
```

## 3. Ortam ayarlarını düzenle

Dosya Yöneticisi'nde gizli dosyaları göster ve `.env` dosyasındaki ilgili satırları düzenle. Veritabanı ve kullanıcı adlarını cPanel'de görünen ön ekleriyle birlikte yaz.

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://alanadiniz.com
APP_NAME="Site Adı"
APP_SLOGAN="Site sloganı"
ADMIN_NAME="Yönetim Paneli"
ADMIN_SLOGAN=""
CHALLENGE_TITLE="Çevrim Yarışması"
BRAND_LOGO=logo_23445125123.png

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=CPANEL_KULLANICI_ADI_yarisma
DB_USERNAME=CPANEL_KULLANICI_ADI_dbuser
DB_PASSWORD="VERITABANI_SIFRESI"

BC_EMAIL="BETCONSTRUCT_EPOSTA"
BC_PASSWORD="BETCONSTRUCT_SIFRESI"
BC_TOTP="BETCONSTRUCT_TOTP_ANAHTARI"
BC_SPORT_CURRENCY=TRY
```

`BC_TOTP` alanına iki aşamalı doğrulama kurulurken verilen sabit Base32 anahtarını yaz. Altı haneli kod süreli olduğu için burada çalışmaz.

## 4. İlk kurulumu tamamla

Aşağıdaki komutları yalnızca yeni kurulumda, boş veritabanıyla çalıştır.

```bash
/opt/cpanel/ea-php83/root/usr/bin/php artisan key:generate --force
/opt/cpanel/ea-php83/root/usr/bin/php artisan migrate --seed --force
/opt/cpanel/ea-php83/root/usr/bin/php artisan storage:link
/opt/cpanel/ea-php83/root/usr/bin/php artisan config:cache
```

- **Logo** dosyasını `public/storage/logos/` klasörüne yükle. Gerekirse `logos` klasörünü oluştur. `BRAND_LOGO` alanına yalnızca dosya adını yaz. `public/storage` bağlantısı zaten varsa `storage:link` adımını atla.
- **Yönetim paneli** için `https://alanadiniz.com/admin` adresini aç. İlk girişte `admin@admin.com` ve `password` kullan. Siteyi yayına açmadan önce `/profile/password` sayfasından e-posta adresini ve şifreyi değiştir.
- **Etkinlik** oluşturmak için `/admin/bc-events` sayfasını aç. Sıralamayı `https://alanadiniz.com/challenge` adresinden kontrol et.

## 5. Cron görevini ekle

**cPanel → Cron Jobs → Add New Cron Job** bölümünde **Once Per Minute** seç. Dakika, saat, gün, ay ve haftanın günü alanlarının her birine `*` gelmeli.

**Command** alanına kullanıcı adını değiştirerek yalnızca şu satırı yapıştır.

```bash
cd /home/CPANEL_KULLANICI_ADI/www && /opt/cpanel/ea-php83/root/usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

Tek cron kaydı yeterli. Laravel her dakika zamanı kontrol eder ve `bc:sync-players` ile `bc:sync-sport-bets` görevlerini 10 dakikada bir çalıştırır.

Görevleri listelemek için **Terminal** üzerinden çalıştır.

```bash
cd /home/CPANEL_KULLANICI_ADI/www && /opt/cpanel/ea-php83/root/usr/bin/php artisan schedule:list
```

## Sonraki güncellemeler

Önce veritabanını yedekle. Dosyaları güncellerken `.env` ve `storage/app/public/logos/` klasörünü koru. `APP_KEY` değerini değiştirme ve ilk kurulumdaki `--seed` adımını tekrarlama.

```bash
cd /home/CPANEL_KULLANICI_ADI/www
/opt/cpanel/ea-php83/root/usr/bin/php /opt/cpanel/composer/bin/composer install --no-dev --optimize-autoloader
/opt/cpanel/ea-php83/root/usr/bin/php artisan migrate --force
/opt/cpanel/ea-php83/root/usr/bin/php artisan config:cache
/opt/cpanel/ea-php83/root/usr/bin/php artisan view:clear
```

Yalnızca `.env` değiştiyse proje kökünde `/opt/cpanel/ea-php83/root/usr/bin/php artisan config:cache` çalıştırman yeterli.

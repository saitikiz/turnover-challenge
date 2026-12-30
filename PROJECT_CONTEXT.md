# Proje bağlamı: turnover-challenge

Bu dosya, projeyi ilk kez gören bir yapay zekâ ya da geliştirici içindir. Önce bunu oku, sonra yalnızca ihtiyacın olan dosyalara bak. Önemli bir değişiklik yaptığında ilgili bölümü ve en alttaki geliştirme günlüğünü güncelle.

Son güncelleme: 30 Aralık 2026

## 1. Özet

Sunucu tarafında Blade ile çalışan, küçük bir Laravel yönetim paneli iskeleti. Kod yapısı QuickAdminPanel üretecinin çıktısına benziyor. Şu an içinde olanlar:

- Oturum açma/kapama, e-posta ile şifre sıfırlama, profil ve şifre değiştirme, kendi hesabını silme. Kayıt olma kapalı.
- Rol ve izin tabanlı yetkilendirme (kullanıcı → roller → izinler).
- Etkinlikler (`/admin/bc-events`): tarih aralığı, ödül dağılımı ve kurallar etkinlik başına panelden yönetilir.
- Çevrim listeleri (`/admin/bc-turnovers`): etkinlik seçilir; tek sayfada Toplam (ilk açılan), Casino ve Spor sekmeleri; çevrime göre sıralı, salt okunur.
- Herkese açık yarışma sayfası (`/challenge`) kullanıcı adlarını maskeler. Etkinliğin ödül dağılımındaki sıra sayısı kadar oyuncu gösterir, üst sınır 100 kişidir.
- Dört yönetim ekranı: izinler, roller, kullanıcılar, departmanlar (departmanlar üst/alt ağaç yapısında).
- BetConstruct (BC) backoffice'e giriş yapıp casino ve spor bahis tutarlarını 10 dakikada bir veritabanına yazan iki komut.
- Departmanlar için bir REST API iskeleti (şu an kullanılamaz durumda, 6. bölüme bak).

BC oyuncu verisi veritabanına yazılıyor ve panelde salt okunur bir listede gösteriliyor.

| Bileşen | Sürüm |
|---|---|
| Laravel | 12.78 (`^12.0`) |
| PHP | en az 8.2; 8.5.4 ile denendi |
| laravel/ui | 4.6 (oturum controller'larının trait'leri buradan gelir) |
| laravel/sanctum | 4.5 |
| yajra/laravel-datatables-oracle | 12.7 (kurulu, PHP kodunda kullanılmıyor) |
| PHPUnit | 11.5 |
| Veritabanı | MySQL/MariaDB; testler bellekte SQLite kullanır |
| Arayüz | CoreUI 3.2, Bootstrap 4, jQuery, DataTables, Select2 (hepsi CDN'den) |

Laravel 12'nin güvenlik desteği 24 Şubat 2027'de bitiyor. Laravel 13 en az PHP 8.3 istiyor.

## 2. Kurulum ve komutlar

```bash
composer install
cp .env.example .env          # sonra .env içinde DB_* değerlerini doldur
php artisan key:generate
php artisan migrate --seed    # boş bir veritabanında
php artisan serve
```

Seeder'ın oluşturduğu giriş: `admin@admin.com` / `password`. Yalnızca geliştirme içindir, canlıya çıkmadan değiştirilmeli.

Seeder'lar sabit id ile `insert` yapar; aynı veritabanında ikinci kez çalıştırılırsa hata verir. `npm` adımı gerekmez, çünkü hiçbir sayfa `@vite` kullanmıyor. Vite 4 yapılandırması duruyor ama devrede değil.

Testler:

```bash
php artisan test                                      # php.ini içinde pdo_sqlite açıksa
php -d extension=pdo_sqlite vendor/bin/phpunit        # açık değilse
```

`phpunit.xml` içindeki SQLite ayarını kaldırma: testler `RefreshDatabase` kullanır, yani bağlandığı veritabanındaki tabloları silip yeniden kurar.

### Her kurulumun marka ayarları

Her sitenin kendi `.env` dosyasında `APP_URL` ve aşağıdaki değerleri ayarla.

```dotenv
APP_NAME="Örnek Site"
APP_SLOGAN="Birlikte yarışıyoruz"
ADMIN_NAME=""
ADMIN_SLOGAN=""
BRAND_LOGO=logo_23445125123.png
CHALLENGE_TITLE="Çevrim Yarışması"
CHALLENGE_COUNTDOWN_LABEL="ÖDÜL KAZANMANA KALAN SÜRE"
CHALLENGE_UPCOMING_LABEL="BAŞLAMASINA KALAN SÜRE"
```

Panel adı ve sloganı boşsa site değerleri kullanılır. Etkinlik kurallarında `[site_adi]` ve `[yarisma_adi]` yayın sırasında yerlerine yazılır.

1. `public/storage` yoksa proje kökünde bir kez `php artisan storage:link` çalıştır. Laravel bağlantısı varsa `public/storage/logos/` ile `storage/app/public/logos/` aynı klasördür. Bağlantı desteklenmiyorsa doğrudan `public/storage/logos/` klasörünü oluştur.
2. Logoyu bu klasöre yükle. `BRAND_LOGO` yalnızca dosya adını alır. İngilizce harf veya rakamla başla, ad içinde nokta, alt çizgi ve tire kullanabilirsin. PNG, JPG, JPEG, WebP ve GIF desteklenir. Dosya yoksa marka adı görünür.
3. Sunucuda `.env` değişince `php artisan config:cache` çalıştır. Aynı adlı logo değiştiğinde görselin adresi dosya tarihine göre yenilenir.

Git güncellemeleri logolara dokunmaz. Dosyaları silerek yeniden dağıtım yapıyorsan `.env` ve logoların bulunduğu fiziksel klasörü koru. Yeni sürümde gerekirse bağlantıyı yeniden kur.

## 3. Hangi dosyada ne var

| Konu | Dosya |
|---|---|
| Web rotaları (oturum, `admin.*`, `profile.*`) | `routes/web.php` |
| API rotaları (`/api/v1/departments`) | `routes/api.php` |
| Middleware listesi ve sırası | `app/Http/Kernel.php` |
| İzinlerin Gate'e yüklenmesi | `app/Http/Middleware/AuthGates.php` |
| Dil seçimi (`?change_language=`) | `app/Http/Middleware/SetLocale.php` |
| Panel controller'ları | `app/Http/Controllers/Admin/` |
| Oturum, şifre, profil | `app/Http/Controllers/Auth/` (profil: `ChangePasswordController`) |
| Doğrulama ve yazma yetkisi | `app/Http/Requests/` (Store / Update / MassDestroy) |
| Modeller | `app/Models/` (`User`, `Role`, `Permission`, `Department`) |
| Rota ad alanı, `/home` yönlendirmesi, API hız sınırı | `app/Providers/RouteServiceProvider.php` |
| Tablolar / başlangıç verisi | `database/migrations/`, `database/seeders/` |
| Panel iskeleti ve sol menü | `resources/views/layouts/admin.blade.php`, `resources/views/partials/menu.blade.php` |
| Ekranlar | `resources/views/admin/<modül>/` |
| Metinler (yalnızca İngilizce) | `resources/lang/en/` (`cruds.php` alan adları, `global.php` ortak metinler, `panel.php` site adı) |
| Tarih biçimi ve diller | `config/panel.php` |
| BC girişi ve rapor isteği | `app/Services/BC/BackofficeClient.php` (2FA kodu: `Totp.php`) |
| BC komutları | `app/Console/Commands/BcSyncPlayers.php`, `BcSyncSportBets.php` (zamanlama: `app/Console/Kernel.php`) |
| BC çevrimleri | casino: `app/Models/BcCasinoTurnover.php`, tablo `bc_casino_turnovers`; spor: `BcSportTurnover.php`, tablo `bc_sport_turnovers`; toplam: `BcTotalTurnover.php`, view `bc_total_turnovers`; üç sekmeli ekran: `Admin/BcTurnoversController.php`, `resources/views/admin/bcTurnovers/` |
| Etkinlikler | `app/Models/BcEvent.php` (tarih, durum, ödül hesapları, kural temizliği), `Admin/BcEventsController.php`, `SaveBcEventRequest.php`, `resources/views/admin/bcEvents/`, tablo `bc_events` |
| Yarışma sayfası | `app/Http/Controllers/ChallengeController.php`, `resources/views/challenge.blade.php`, `public/css/challenge.css`, `config/challenge.php`, `public/images/challenge-cup.svg` |
| Site ve panel markası | `config/branding.php`, `app/Support/BrandLogo.php`, `resources/views/partials/admin-brand.blade.php`, `public/storage/logos/` |
| BC ayarları | `config/bc.php`, `.env` içindeki `BC_*` |
| Testler | `tests/Feature/` (`AuthTest`, `AdminPanelTest`, `BcEventsTest`, `BcSyncPlayersTest`, `ChallengePageTest`) |

## 4. Yetkilendirme nasıl çalışır

1. Her web isteğinde `AuthGates`, tüm rolleri izinleriyle birlikte okur ve her izin başlığı için bir Gate tanımlar.
2. Kullanıcının rollerinden biri o izne sahipse Gate izin verir.
3. Controller'lar `abort_if(Gate::denies('role_access'), 403)`, Request sınıfları `Gate::allows('role_create')`, Blade dosyaları `@can('role_access')` ile kontrol eder.

İzin adı kalıbı `<modül>_<access|create|edit|show|delete>`. Ek olarak `user_management_access` (menü grubu) ve `profile_password_edit` var. İzin başlığı kodda anahtar olarak kullanılır: panelden bir iznin adını değiştirmek ilgili ekranı herkese kapatır.

Başlangıç rolleri: `1 = Admin` (tüm izinler), `2 = User` (yalnızca departmanlar ve kendi profili). `User::is_admin`, rol id'sinin 1 olmasına bakar.

### Yeni modül ekleme sırası

1. Migration ve model (`SoftDeletes`, `$fillable`, `serializeDate` mevcut modellerdeki gibi).
2. `PermissionsTableSeeder` içine beş izin. Kurulu bir veritabanına ayrıca eklenip role bağlanmalı (örnek: `2026_12_24_000006_add_bc_sport_turnover_access_permission.php`).
3. `Store…Request`, `Update…Request`, `MassDestroy…Request`.
4. `app/Http/Controllers/Admin/` altında controller. En yakın örnek: `DepartmentController`.
5. `routes/web.php` içinde önce `…/destroy` (massDestroy), sonra `Route::resource`. Sıra önemli, tersi olursa toplu silme çalışmaz.
6. `resources/views/admin/<modül>/` ekranları, menü bağlantısı ve `cruds.php` metinleri.
7. `tests/Feature/AdminPanelTest.php` içindeki listeye modülü ekle.

## 5. BC (BetConstruct) oyuncu verisi

```bash
php artisan bc:sync-players       # casino: oyuncu raporu -> bc_casino_turnovers
php artisan bc:sync-sport-bets    # spor: bahis raporu -> bc_sport_turnovers
php artisan schedule:work         # yerelde zamanlayıcı: 10 dakikada bir çalıştırır
```

Canlı sunucuda `schedule:work` yerine cron gerekir: `* * * * * cd /proje && php artisan schedule:run`. Zamanlayıcı çalışmıyorsa veri güncellenmez. Cron'u sunucuda Sait kuracak; bu bilgisayar yalnızca çalışma alanı, buraya zamanlanmış görev ekleme.

**Tablolar:** `bc_casino_turnovers` ve `bc_sport_turnovers` birebir aynı yapıdadır: `id`, `event_id`, `player_id` (ikisi birlikte benzersiz), `name`, `username`, `turnover`, `created_at`, `updated_at`, `deleted_at`. Birine sütun eklenirse diğerine de eklenmeli.

**Toplam** (`bc_total_turnovers`): Tablo değil, veritabanı view'u; model `BcTotalTurnover`, yalnızca okunur. Casino veya spor tablosunda bulunan her oyuncu için tek satırda `casino_turnover`, `sport_turnover` ve ikisinin toplamı olan `turnover` verir. Yalnızca birinde olan oyuncular da dahildir, diğer tutar 0 görünür (Sait'in kararı). `id` sütunu yoktur, anahtar `event_id` + `player_id`. Sorguda `event_id` filtresi unutulmamalı. Soft delete yapılmış kayıtlar sayılmaz. Casino veya spor tablosunun sütunları değişirse view'u yeni bir migration ile yeniden oluştur. Casino tutarı oyuncunun kendi para biriminde olduğu için TRY dışı bir oyuncuda toplam iki birimi karıştırır.

**Kayıt kuralı** (casino): `player_id` BC'deki `PlayerId` ve benzersiz. Kayıt varsa `name`, `username` ve `turnover` güncellenir, yoksa eklenir. `updated_at` son eşitleme zamanıdır. Soft delete yapılmış oyuncu silinmiş kalır ama tutarı güncellenir. Raporda artık görünmeyen oyuncuya dokunulmaz.

**Spor bahisleri** (`bc_sport_turnovers`): `GetBetReport` ile dönemdeki tüm bahisler çekilir, `EquivalentAmount` değerleri `ClientId` bazında toplanır ve oyuncu başına tek satır yazılır (`ClientId`, `player_id` sütununa yazılır). Her çalıştırma dönemin tamamını yeniden toplar, eski tutarın üstüne eklemez. İki tablodaki `player_id` aynı kimliktir (kullanıcı adlarıyla doğrulandı) ve tablolar bu alanla birleştirilebilir, ama spor oynayan herkes casino tablosunda bulunmaz. `name`, casino raporundaki gibi "Soyad Ad" sırasında yazılır (`ClientLastName` + `ClientFirstName`); casino adı bazen ikinci adı da içerdiği için eşleştirmeyi ada göre değil `player_id` ile yap. Toplama tüm bahis durumları dahildir, iade edilenler (`State: 2`) de.

**Para birimi:** Spor tutarları `BC_SPORT_CURRENCY` biriminde istenir ve Sait'in kararıyla TRY'dir. İstek para birimini kendisi gönderir, BC'deki kullanıcı ayarına bağlı değildir. `bc_casino_turnovers.turnover` ise oyuncunun kendi para birimindedir (neredeyse hep TRY).

**Ayarlar** (`config/bc.php`, `.env`):

| Anahtar | Varsayılan | Anlamı |
|---|---|---|
| `BC_EMAIL`, `BC_PASSWORD`, `BC_TOTP` | yok | Giriş bilgileri ve 2FA gizli anahtarı |
| `BC_SPORT_CURRENCY` | TRY | Spor bahis tutarlarının çevrildiği para birimi |

`turnover` sütunu oyuncunun toplam **bahis** tutarıdır (`BetAmount`) ve panelde "Çevrim Miktarı" adıyla görünür; Sait onayladı. Dönem artık `.env`'den değil, etkinlikten gelir.

**Etkinlikler** (`bc_events`):

- `starts_on` ve `ends_on` Türkiye saatine göre gündür: ilk günün 00:00:00'ı ile son günün 23:59:59'u. 24-31 Aralık 2026 ilk etkinlik olarak migration ile eklenir.
- Komutlar süren etkinliği eşitler; biten etkinlik, son dakikaların bahisleri için bir gün daha eşitlenir. Süren etkinlik yoksa BC'ye istek atılmaz.
- Her etkinliğin çevrimi `event_id` ile ayrı saklanır, geçmiş sonuçlar kalır. Etkinlik tarihleri çakışamaz.
- Başlamış etkinliğin başlangıcı, bitmiş etkinliğin iki tarihi de değiştirilemez; yoksa toplanmış çevrimler aralığa uymaz.
- `prizes` JSON'dur: 1. sıradan başlayarak `[{count, amount}]`. Sıra aralıkları, kazanan sayısı ve havuz bundan hesaplanır. Tutar 0 ise o sıra ödülsüzdür ve kazanan sayılmaz. Hazır dağılım `config/challenge.php` içinde.
- `rules` CKEditor ile ayrı sayfada düzenlenir ve kaydedilirken `BcEvent::setRulesAttribute` ile temizlenir, çünkü herkese açık sayfada HTML olarak basılır. Yeni etkinlik, kural metni bulunan en son etkinliğin kurallarını kopyalar.
- Sıralamada yalnızca etkinliğe ait pozitif toplam çevrimi olan gerçek oyuncular yer alır.

**Yarışma sayfası** (`/challenge`, herkese açık): Veri `bc_total_turnovers` view'undan gelir, 1 saniye cache'lenir (`challenge:board:<etkinlik id>`). Sayfaya ve cache'e yalnızca gizlenmiş kullanıcı adı (`ko***8`) ve toplam yazılır; ad, tam kullanıcı adı ve `player_id` HTML'e asla konmamalı. Renkler: zemin `rgb(27, 32, 46)` ve onun mavi tonları, vurgulu yazılar gümüş/beyaz; yeşil ve sarı yazı kullanılmaz (Sait). Süren etkinliği gösterir; yoksa son biteni, o da yoksa başlayacak olanı. Geri sayım etkinliğin sonunda Türkiye saatiyle biter. Sayfa sıralamayı dakikada bir kendisi yeniler; "canlı" yazısı yalnızca son eşitleme 30 dakikadan yeniyse görünür. **Açık konu:** İlk etkinliğin kural metni başka bir sitenin (Alobet) sayfasından uyarlanmış taslaktır, Sait henüz onaylamadı. Yayına almadan önce panelden kontrol edilmeli.

**Yetki:** Çevrim sayfasında her sekmenin kendi izni vardır: `bc_total_turnover_access`, `bc_casino_turnover_access`, `bc_sport_turnover_access`. Kullanıcı yalnızca izinli olduğu sekmeyi görür, hiçbiri yoksa 403 alır. Hepsi yalnızca Admin rolündedir, çünkü gerçek oyuncu bilgisi gösterir. Seeder `bc_` ile başlayan izinleri User rolüne vermez. Saatler UTC'dir (`config/app.php`).

- Giriş akışı: `accounts-bc.com` girişi, 2FA, `authorize` formu, `ssocallback`, `CheckAuthentication`. Sonraki istekler `authentication` header'ındaki token ile yapılır.
- **Oturum:** Token cache'te şifreli saklanır (`bc:session`). Oturum yoksa giriş yapılır; varsa her çalıştırma önce `CheckAuthentication` ile yeniler, sunucu yeni token verirse o saklanır. Oturum düşmüşse ya da rapor sunucusu token'ı reddederse aynı çalıştırmada yeniden giriş yapılır ve oturumun kaç saniye yaşadığı loga yazılır. Denemelerde BC yeni token vermedi, aynısı geçerli kaldı; bu çağrının 1 saatlik süreyi uzatıp uzatmadığı ölçülmedi. Girişte sunucu 1 saat bildiriyor (`expires_in: 3600`). `php artisan cache:clear` oturumu siler, sonraki çalıştırma yeniden giriş yapar.
- **Rapor sunucusu geçersiz token'da HTTP 200 döner**, hata gövdededir: `ErrorId: 401`, "Partner not recognized". `CheckAuthentication` ise gerçek 401 döner.
- İstek 2000'lik sayfalarla atılır; 24 Aralık 2026'da 1087 oyuncu tek istekte geldi.
- Tutarlar oyuncunun kendi para birimindedir. Neredeyse hepsi TRY; TUS olan bir oyuncu da var ve para birimi tabloda tutulmuyor.
- Loga yalnızca kaydedilen oyuncu sayısı yazılır. `bc_casino_turnovers` gerçek kişi adları içerir. Token, çerez, şifre ve oyuncu verisini koda, loga ya da bu dosyaya yazma.

## 6. Bilinen sorunlar ve hassas noktalar

İlk üç madde yükseltmeden önce de kodda vardı. Denenerek doğrulandı, henüz düzeltilmedi.

1. **Panelden ilk departman eklenemiyor.** `parent_id` zorunlu, ama boş tabloda seçilecek üst departman yok. Kök departmana izin vermek için iki Request sınıfında `nullable`, iki formda `required` kaldırılmalı.
2. **Var olmayan üst departman 500 hatası veriyor.** `parent_id` için `exists` kuralı yok. `roles.*` ve `permissions.*` alanlarında da bu kural eksik.
3. **API, Admin için bile 403 dönüyor.** `AuthGates` yalnızca `web` grubunda. Token ile giriş için `User` modelinde `HasApiTokens` da yok.
4. **Admin kendini silebiliyor.** Panelde son yöneticiyi koruyan bir kontrol yok.
5. **Şifre ataması.** `User::setPasswordAttribute` düz metni kendisi hash'ler, hash verilirse olduğu gibi bırakır. `password` alanına ayrıca `hashed` cast ekleme.
6. **`email_verified_at`** özel accessor/mutator kullanır ve metin döner, Carbon nesnesi değil.
7. **Silme işlemleri soft delete.** Silinen kullanıcının e-postası `unique` kuralına takılmaya devam eder. Yalnızca "hesabımı sil" e-postanın başına zaman damgası ekler.
8. **Migration'ların çoğunda `down()` yok**, `migrate:rollback` tabloları geri almaz.
9. **Eski Laravel dizin yapısı korunuyor.** `Kernel.php`, `Handler.php` ve provider'lar Laravel 12'de çalışır; middleware'i `bootstrap/app.php` yerine `app/Http/Kernel.php` içine ekle. Rotalar `'Controller@metot'` biçiminde ve `RouteServiceProvider::$namespace` değerine bağlı.
10. **`.env` anahtarları eski adlarıyla** okunuyor: `CACHE_DRIVER`, `BROADCAST_DRIVER`. Yeni adlar (`CACHE_STORE` vb.) etkisiz kalır.
11. **`tests/Browser/` çalışmıyor.** Laravel Dusk kurulu değil ve `DuskTestCase` sınıfı yok. PHPUnit bu klasörü çalıştırmaz.
12. Arayüz CDN'lere bağlı, internet olmadan bozuk görünür.
13. **`app/Services/BarkNotifier.php` kullanılmıyor ve çalışmaz.** Başka bir projeden gelmiş; projede olmayan `CompanyProfile` modelini ve `config/bark.php` dosyasını bekliyor.

## 7. Geliştirme günlüğü

### 24 Aralık 2026: Laravel 10 → 12

- `composer.json`: Laravel 12 ve uyumlu paket sürümleri. `laravel/ui`, `require-dev` yerine `require` altında, çünkü oturum sayfaları ona bağlı ve `composer install --no-dev` ile kurulan canlı ortam çalışmazdı. `composer.lock` oluşturuldu.
- Modeller: Laravel 10'dan beri etkisiz olan `$dates` kaldırıldı.
- `config/database.php`: PHP 8.5'te kullanımdan kalkan `PDO::MYSQL_ATTR_SSL_CA` uyarısı giderildi.
- `config/sanctum.php`: Sanctum 4 anahtar adları.
- `personal_access_tokens` migration'ı projeye kopyalandı, Sanctum 4 bunu artık kendisi yüklemiyor.
- `phpunit.xml`: PHPUnit 11 düzeni, bellekte SQLite, yalnızca teste ait `APP_KEY`.
- Testler: `AuthTest` ve `AdminPanelTest` eklendi. `ExampleTest`, `/` adresinin `/login` sayfasına yönlenmesini bekleyecek şekilde düzeltildi.
- `.gitignore` genişletildi, `storage/app/public/.gitignore` eklendi.
- Sonuç: 27 test, hem SQLite hem MariaDB 10.4 üzerinde geçti. Giriş, rol listesi ve kullanıcı formu tarayıcıda da açıldı.

### 24 Aralık 2026: BC servisi ve kullanıcı departmanı

- BC servisinden bu projede karşılığı olmayan kasa kapanışı ve belge aktarımı sınıfları kaldırıldı; geriye giriş ve rapor isteği kaldı. İlk eklenen `getReportByGame` isteği yanlış rapordu, `getReportByPlayer` ile değiştirildi.
- Windows'ta PHP'nin sertifika dosyası tanımlı değilse BC istekleri işletim sisteminin sertifika deposunu kullanır.
- Kullanıcıdan departman kaldırıldı: `users.department_id` sütunu (yeni migration), formlar, liste, detay sayfası, model ilişkileri ve doğrulama kuralları. Departmanlar ekranı duruyor.
- Testler loga yazmaz (`phpunit.xml` içinde `LOG_CHANNEL=null`).

### 24 Aralık 2026: Oyuncu verisi veritabanında

- `bc_players` tablosu, `BcPlayer` modeli ve `bc:sync-players` komutu eklendi; yalnızca loglayan `bc:report-by-player` komutu kaldırıldı.
- Komut `app/Console/Kernel.php` içinde 10 dakikada bir çalışacak şekilde zamanlandı. Kuyruk işçisi gerektirmediği için ayrı bir job yazılmadı.
- Oyuncu listesi ekranı, menü bağlantısı ve `bc_player_access` izni eklendi. İzni kurulu veritabanına migration, yeni kurulumda seeder ekler.
- `bc_players` tablosuna kullanıcı adı eklendi. Spor bahisleri için `bc:sync-sport-bets` komutu ve `bc_sport_turnovers` tablosu eklendi.
- Spor bahisleri için panel sayfası ve `bc_sport_turnover_access` izni eklendi.
- Toplam 34 test geçiyor.

### 25 Aralık 2026: Tablo adları ve ortak yapı

- `bc_players` tablosu `bc_casino_turnovers` oldu. Model, controller, ekran, adres ve izin adları da buna uyarlandı (`bc_player_access` → `bc_casino_turnover_access`). Komut adları değişmedi.
- `bc_sport_turnovers.client_id` sütunu `player_id` oldu ve `name` eklendi. Migration: `2026_12_25_000001_standardize_bc_turnover_tables.php`; önceki migration'lar eski adları kullanmaya devam eder.
- Menü adları: "Casino Turnovers" ve "Sport Turnovers".
- `bc_total_turnovers` view'u, "Total Turnovers" sayfası ve `bc_total_turnover_access` izni eklendi. Toplam 35 test geçiyor.
- Herkese açık `/challenge` sayfası eklendi: sıralama, geri sayım, ödül tablosu ve kurallar. Toplam 40 test geçiyor.
- Paneldeki üç ayrı çevrim sayfası tek "Turnovers" sayfasında sekmelere toplandı, eski üç adres kaldırıldı. `/challenge` renkleri lacivert ve gümüş oldu.
- Etkinlik yönetimi eklendi: `bc_events` tablosu, dört `bc_event_*` izni (yalnızca Admin), ödül formu ve kurallar sayfası. `BC_REPORT_FROM/TO` ayarları kaldırıldı. HTML temizliği için `symfony/html-sanitizer` kuruldu.
- Spor raporunun son dakikası (23:59:00-23:59:59) atlanıyordu, düzeltildi. Toplam 49 test geçiyor.
- `/challenge` ekranında tarih ve sayaç aynı başlıkta toplandı. Sıralama kendi içinde kaydırılır. Kurallar ve ödül tablosu aynı sayfada düğmelerle açılır. Yenile düğmesi, dakikalık otomatik güncellemeyle aynı listeyi ister.
- Sıralama doğrudan `bc_total_turnovers` verilerinden oluşturulur. Ödüller yalnızca etkinliğin kayıtlı dağılımından hesaplanır.
- Site ve panel adları, sloganlar, yarışma başlığı, sayaç metinleri ve logo dosya adı kurulumun `.env` ayarlarına bağlandı. Logo `public/storage/logos/` altından sunulur.

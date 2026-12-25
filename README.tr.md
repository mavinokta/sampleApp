[English](README.md) | [Deutsch](README.de.md) | **Türkçe**

# sampleApp — CodeIgniter 4 + Shield Modüler Platformu

**sampleApp**, **CodeIgniter 4.7.7+** ve resmi CodeIgniter eklentileri üzerine inşa edilmiş, %100 pariteli çift motorlu arayüz (**SSR HTML + Alpine.js** ve **Vue 3 MPA + Tailwind CSS v4**) sunan temiz çekirdekli (Clean-Core) modüler web uygulaması platformudur.

### Resmi CodeIgniter & Ön Yüz Teknoloji Yığını
- **Arka Uç (Resmi CodeIgniter Paketleri):**
  - `codeigniter4/framework` (`^4.7.7`) — Temiz çekirdek çatı (`44` stok çekirdek PHP dosyası byte-byte orijinal korunur)
  - `codeigniter4/shield` (`^1.5`) — Oturum kimlik doğrulama, RBAC grup/yetki matrisi, E-posta 2FA, Magic Link ve Bearer PAT tokenları
  - `codeigniter4/settings` (`^2.4`) — Veritabanı destekli küresel ve kullanıcı kapsamlı (`user:{id}`) çalışma zamanı ayarları
  - `codeigniter4/tasks` (`~1.0`) — Zamanlanmış arka plan görev çalıştırıcısı (`php spark tasks:run`)
  - `codeigniter4/queue` (`~1.0`) — Asenkron arka plan iş kuyruğu motoru
  - `codeigniter4/translations` (`^4.7.6`) — Resmi çok dilli sistem ve doğrulama çeviri paketi
- **Çift Motorlu Ön Yüz (`frontend/`):**
  - **HTML Motoru:** Sunucu taraflı CodeIgniter View şablonları + **Alpine.js 3.14** *(yerel Vite paketi; üretimde harici CDN kullanmaz)*
  - **Vue 3 MPA Motoru:** **Vue 3.5+**, **Vite 8**, **Tailwind CSS v4** (6 `data-color-theme` paletli 3 katmanlı TailwindAdmin bileşen kiti), **PrimeVue 4** (`@primevue/themes` Aura teması), **PrimeIcons 7** (`7.0.0` MIT), **Axios 1.23+** ve **MediaPipe Tasks Vision** (`Profile` kamera yüz hizalama için `@mediapipe/tasks-vision`, yerel WASM)

### Dahil Edilen Modüller
- **8 Çekirdek Modül:** `LegalMng`, `MenuMng`, `ModuleMng`, `Profile`, `RoleMng`, `SettingsMng`, `ThemeMng`, `UserMng`
- **2 Referans Modül:** `Sample` (başlangıç örneği) ve `Biblio` (kapsamlı CRUD örneği)

---

## Sistem Gereksinimleri

- **PHP:** `8.3+`
  - Gerekli PHP eklentileri: `intl`, `mbstring`, `mysqli`, `gd` *(WebP desteğiyle)*, `curl`, `openssl`, `fileinfo`
- **Composer:** `2+`
- **Veritabanı:** MySQL `8.0+` veya MariaDB `10.6+`
- **Node.js & npm:** Node.js `20+` *(Vue 3 + Tailwind CSS v4 frontend derlemesi için)*

---

## Adım Adım Sıfırdan Kurulum (Yeni Makinede)

### Adım 1 — Depoyu Klonla

```bash
git clone https://github.com/mavinokta/sampleApp.git
cd sampleApp
```

### Adım 2 — PHP Bağımlılıklarını Kur

```bash
composer install
```

> **Önemli Not:** **`php spark shield:setup` komutunu ÇALIŞTIRMAYIN.** Shield yapılandırması (`Auth.php`, `AuthGroups.php` ve `UserMng` registrar/rota tanımları) stok CodeIgniter 4.7.7 çekirdeği üzerinde zaten hazırdır; `shield:setup` çalıştırmak mevcut yapılandırmayı üzerine yazar.

### Adım 3 — `.env` Dosyası ve Veritabanı Ayarları

1. Örnek ortam dosyasını kopyalayın:
   - **Windows (CMD / PowerShell):** `copy env .env`
   - **Linux / macOS:** `cp env .env`
2. MySQL / MariaDB üzerinde `utf8mb4_unicode_ci` karakter setiyle boş bir veritabanı oluşturun.
3. `.env` dosyasını açıp ortam, uygulama adresi ve veritabanı bağlantı satırlarını düzenleyin:

```ini
CI_ENVIRONMENT = development

app.baseURL = 'http://localhost:8080/'

database.default.hostname = localhost
database.default.database = sampleapp
database.default.username = root
database.default.password =
database.default.DBDriver = MySQLi
database.default.port = 3306
```

*(Laragon, Apache veya Nginx sanal alan adı kullanıyorsanız `app.baseURL` değerini kendi alan adınıza göre güncelleyin.)*

4. Uygulama şifreleme anahtarını üretin:

```bash
php spark key:generate
```

### Adım 4 — Frontend (Vue 3 + Tailwind CSS v4) Paketini Derle

```bash
npm --prefix frontend install
npm --prefix frontend run build
```

> **Test ve Yayın Öncesi Zorunlu Adım:** Derlenmiş paketler (`public/dist/`) depo boyutunu temiz tutmak için `git` içinde tutulmaz. `npm --prefix frontend run build` çalıştırılmadan Vue 3 ön yüzü ve Tailwind CSS v4 stilleri çalışmaz ve `php spark app:check` eksik Vite çıktısı hatası verir. `frontend/` veya `app/Modules/*/Frontend/` altında yapılan her değişiklikten sonra ve canlıya çıkmadan önce bu komutu yeniden çalıştırın.

### Adım 5 — Ortam Kontrolü ve Veritabanı / Yönetici Kurulumu

1. Ortam ön kontrolünü çalıştırın (PHP eklentileri, `.env`, veritabanı bağlantısı, yazma izinleri ve Vite build durumu):

```bash
php spark app:check
```

2. Veritabanı tablolarını, çekirdek modülleri, menüleri ve ilk `superadmin` hesabını kurun:

```bash
php spark app:install
```

*(Shield, Settings ve 8 çekirdek modül migrasyonlarını çalıştırır, ardından etkileşimli olarak ilk `superadmin` bilgilerini ister.)*

Etkileşimsiz kurulum için parametreleri doğrudan verebilirsiniz:

```bash
php spark app:install --email=admin@example.com --username=admin --password=GucluSifre123!
```

### Adım 6 — Referans Modülleri (`Sample` ve `Biblio`) Etkinleştir

Modüllerin mevcut durumunu listeleyin ve referans modülleri kurun:

```bash
php spark module:status
php spark module:status install sample
php spark module:status install biblio
```

*(Alternatif olarak yönetici girişi yaptıktan sonra `/modulemng` ekranından tek tıkla kurulabilir.)*

### Adım 7 — Uygulamayı Başlat ve Doğrula

1. Web sunucusunun `DocumentRoot` dizinini `public/` olarak ayarlayın (Laragon, Apache veya Nginx) ya da hızlı yerel test için dahili geliştirme sunucusunu başlatın:

```bash
php spark serve
```

2. Tarayıcıdan `http://localhost:8080/login` (veya yapılandırdığınız `app.baseURL`) adresine giderek oluşturduğunuz `superadmin` hesabıyla giriş yapın.
3. Kurulum sonrası doğrulama testlerini çalıştırın:

```bash
php spark app:check
php spark module:selftest-all
```

*(İsterseniz tekil olarak `php spark biblio:selftest` veya `php spark sample:selftest` komutlarını da çalıştırabilirsiniz.)*

---

## Kısa Notlar (Linux İzinleri & İsteğe Bağlı Ayarlar)

- **Linux / macOS Yazma İzinleri:** Web sunucusunun yazabilmesi için aşağıdaki klasörlere uygun izin verin:
  ```bash
  chmod -R 775 writable public/uploads
  ```
- **E-posta (SMTP) & Destek Adresi:** E-posta doğrulama veya bildirimler için `.env` içindeki `email.*` ayarlarını doldurun (yalnız `AUTH PLAIN` destekleyen Postfix / CyberPanel sunucularında `email.SMTPAuthMethod = plain` satırını da ekleyin). `/settings` altındaki **Sistem Destek E-Postası (`Site.siteEmail`)** alanını doldurduğunuzda yasal künye ve herkese açık bilgilendirme alanları aynı adresi otomatik kullanır.
- **Çıplak Alan Adı (`www` Olmadan) & `HostScopeFilter`:** `app.baseURL` değeriniz `https://www.example.com/` ise çıplak alan adı isteklerinin reddedilmemesi için `.env` içine `app.allowedHostnames.0 = 'example.com'` ekleyin.
- **Frontend Çıktısını (`public/dist/`) Sunucuya Taşıma:** Gizli `.vite/` klasörünün atlanmaması için canlıya yüklerken `tar` arşivi kullanın (`tar -czf public/dist.tar.gz -C public dist` ile paketleyip sunucuda açın) ve `public/dist/.vite/manifest.json` dosyasının güncel olduğundan emin olun.
- **OpenLiteSpeed / CyberPanel PHP CLI:** Varsayılan `/usr/bin/php` içinde `mbstring`/`intl` eksikse Spark komutlarını panelin PHP 8.3 yoluyla çalıştırın (örn. `/usr/local/lsws/lsphp83/bin/php spark ...`).
- **E-posta Aktivasyonu (`Site.requireEmailActivation`):** Yeni kayıtlar için e-posta aktivasyonu (`EmailActivator`) varsayılan olarak açıktır. Kayıt akışını test etmeden önce SMTP (`email.*`) ayarlayın veya `/settings` → **Üyelik, Erişim & Güvenlik** altından aktivasyon zorunluluğunu değiştirin.
- **Ters Vekil & Çoklu Sunucu `.env` Bayrakları:** Reverse proxy / yük dengeleyici arkasında `.env` içine `APP_BEHIND_PROXY = true` ve `TRUSTED_PROXY_IPS = '...'` ekleyin. Çoklu sunucu ortamında `APP_MULTI_SERVER = true` tanımlayıp Redis/Veritabanı oturum ve önbellek sürücülerini kullanın (`php spark app:check --production` ile denetlenir).
- **Mevcut Kurulumu Güncelleme:** Güncellemeleri çekip `public/dist/` çıktısını yeniledikten sonra çalıştırın:
  ```bash
  php spark migrate --all
  php spark settings:prune-legacy-context
  php spark cache:clear
  ```
- **Canlı Ortam Denetimi:** Yayına almadan önce 18 üretim hazırlık kontrolünü doğrulamak için çalıştırın:
  ```bash
  php spark app:check --production
  ```

---

## İsteğe Bağlı Entegrasyonlar & Zamanlanmış Görevler

### 1. Google OAuth 2.0 (Giriş, Profil Bağlama & KVKK Onaylı Kayıt)
1. **[Google Cloud Console](https://console.cloud.google.com/)** → **Google Auth Platform** ekranında uygulamayı **External** olarak oluşturup **Branding → Authorized domains** altına alan adınızı (`example.com`) ekleyin ve **Audience → Publish app** ile **In production** durumuna alın.
2. **Clients → Create client (Web application)** bölümünde:
   - **Authorized JavaScript origins:** `https://www.example.com`
   - **Authorized redirect URIs** *(ikisini de ekleyin)*:
     - `https://www.example.com/auth/google/callback` *(Giriş ve yeni kayıt ekranları için)*
     - `https://www.example.com/profile/google/callback` *(Profil sayfasından mevcut hesaba bağlama için)*
3. Aldığınız anahtarları `.env` dosyasına ekleyin (`GOOGLE_REDIRECT_URI` isteğe bağlıdır; yeni giriş/kayıt akışı `/auth/google/callback` adresini otomatik kullanır):
   ```ini
   GOOGLE_CLIENT_ID = 'xxxxx.apps.googleusercontent.com'
   GOOGLE_CLIENT_SECRET = 'GOCSPX-xxxxxxxx'
   ```
4. `/settings` → **Üyelik, Erişim & Güvenlik** sekmesinden **Google ile Giriş & Kayıt (OAuth 2.0)** anahtarını dilediğiniz zaman açıp kapatabilirsiniz.

### 2. Telegram Güvenlik & Olay Uyarıları *(Çekirdek Ayarlar)*
1. Telegram'da **@BotFather** üzerinden `/newbot` komutuyla botunuzu oluşturun ve aldığınız token'ı `.env` içine ekleyin:
   ```ini
   TELEGRAM_BOT_TOKEN = '123456:ABC-DEF...'
   ```
2. Güvenlik nedeniyle botlar sizinle ilk mesajı başlatamaz; oluşturduğunuz botu Telegram'da açıp mutlaka **`/start`** mesajı gönderin. Kendi sayısal Chat ID değerinizi `@userinfobot` üzerinden öğrenebilirsiniz.
3. Yönetici panelinde **`/settings?tab=telegram`** sekmesinden ana şalteri (**Telegram Uyarılarını Aktifleştir**), Chat ID'yi, bekleme süresini (cooldown), hatalı giriş eşiğini, başarılı giriş bildirim modunu ve modüllerin eklediği bildirim kategorilerini yönetip **Test Mesajı Gönder** ile doğrulayabilirsiniz (e-posta ve kullanıcı adları KVKK gereği maskelenerek iletilir).

### 3. Destek E-Postalarının IMAP Üzerinden Okunması & Telegram Aktarımı *(Çekirdek Ayarlar)*
1. `/settings` → **Genel Bilgiler** altındaki **Sistem Destek E-Postası (`Site.siteEmail`)** alanına destek posta adresinizi (ör. `destek@example.com`) kaydedin.
2. `.env` içine IMAP bağlantı bilgilerini ekleyin (`SUPPORT_IMAP_USER` boş bırakılırsa `Site.siteEmail` otomatik kullanılır):
   ```ini
   SUPPORT_IMAP_HOST = 'mail.example.com'
   SUPPORT_IMAP_PORT = 993
   SUPPORT_IMAP_PASS = 'DESTEK_MAIL_SIFRESI'
   SUPPORT_IMAP_FOLDER = 'INBOX'
   ```
3. Sunucuda IMAP erişimini ve okuma köprüsünü doğrulamak için çalıştırın:
   ```bash
   php spark settings:check-support-mail --dry-run
   ```
4. Kontrol sıklığını (`15 / 30 / 60 / 120` dakika) **`/settings?tab=telegram`** sekmesinden doğrudan değiştirebilirsiniz.

### 4. Zamanlanmış Görevler (`codeigniter4/tasks` & Sunucu Cron)
Modüllerin kaydettiği arka plan görevlerini (destek posta kutusu IMAP taraması, süresi dolan güvenlik/denetim token temizliği, kalp atışı vb.) listelemek ve çalıştırmak için:
```bash
php spark tasks:list
php spark tasks:enable
```
Sunucu `crontab -e` içine yalnızca **tek bir** satır eklenir (`cron` her dakika tetikler; her görev yalnızca kendi ayarlı periyodunda çalışır):
```cron
# Standart Linux / Ubuntu sunucular:
* * * * * cd /path/to/sampleApp && php spark tasks:run >> /dev/null 2>&1

# OpenLiteSpeed / CyberPanel sunucular (PHP 8.3 tam yolu ile):
* * * * * cd /home/example.com/sampleApp && /usr/local/lsws/lsphp83/bin/php spark tasks:run >> /dev/null 2>&1
```

---

## Lisans

**[MIT Lisansı](LICENSE)** altında yayınlanmıştır — `Copyright (c) 2026 bluepoint`.

Kullanılan tüm doğrudan bağımlılıklar MIT ile tam uyumlu açık kaynak lisanslarına sahiptir (`CodeIgniter 4`, `Shield`, `Settings`, `Tasks`, `Queue`, `Translations`, `TailwindAdmin Free`, `Vue 3`, `Vite`, `Tailwind CSS v4`, `PrimeVue 4`, `PrimeIcons 7.0.0`, `Alpine.js`, `Axios` — **MIT**; `laminas/laminas-escaper` — **BSD-3-Clause**; `@mediapipe/tasks-vision` — **Apache-2.0**). Tüm üçüncü taraf telif bildirimleri **[LICENSE](LICENSE)** dosyasında yer alır.

[English](README.md) | [Deutsch](README.de.md) | **Türkçe**

# sampleApp — CodeIgniter 4 + Shield Modüler Platformu

**sampleApp**, **CodeIgniter 4.7.6+**, **CodeIgniter Shield** ve **CodeIgniter Settings** üzerine inşa edilmiş, çift motorlu arayüz (**HTML + Alpine.js** ve **Vue 3 MPA / Tailwind CSS v4**) sunan modüler web uygulaması iskeletidir.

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

> **Önemli Not:** **`php spark shield:setup` komutunu ÇALIŞTIRMAYIN.** Shield yapılandırması (`Auth.php`, `AuthGroups.php`, `Routes.php`) projede zaten hazırdır; `shield:setup` çalıştırmak mevcut yapılandırmayı üzerine yazar.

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
- **Zamanlanmış Görevler (`codeigniter4/tasks`):** Zamanlanmış görev kullanan modüller için sunucu `crontab` listesine `* * * * * cd /path/to/sampleApp && php spark tasks:run >> /dev/null 2>&1` satırını ekleyin.
- **Google OAuth:** Sosyal giriş kullanılacaksa `.env` içine `GOOGLE_*` istemci bilgilerini tanımlayın.
- **Canlı Ortam Denetimi:** Yayına almadan önce production kurallarını doğrulamak için çalıştırın:
  ```bash
  php spark app:check --production
  ```

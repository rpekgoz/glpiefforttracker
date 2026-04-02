# Ultron ITSM Effort Tracker - Kurulum Dökümanı

Bu eklenti, GLPI üzerindeki biletlere (Ticket) harcanan eforun hem yanıt (Follow-up) hem de çözüm (Solution) aşamasında zorunlu olarak girilmesini ve bu eforların kümülatif raporlanmasını sağlar.

## Sistem Gereksinimleri
- **GLPI Sürümü:** >= 10.0.0 (v11.x tam uyumludur)
- **PHP:** >= 8.1
- **Kütüphane:** `PhpSpreadsheet` (XLSX export için gereklidir)

## Kurulum Adımları

1. **Dosyaları Kopyalayın:**
   `efforttracker` klasörünü GLPI kurulumunuzun altındaki `plugins/` dizinine kopyalayın:
   ```bash
   cp -r efforttracker /var/www/glpi/plugins/
   ```

2. **Dizin İzinlerini Ayarlayın:**
   Eklenti klasörünün web sunucusu kullanıcısı (genellikle `www-data`) tarafından okunabilir olduğundan emin olun:
   ```bash
   chown -R www-data:www-data /var/www/glpi/plugins/efforttracker/
   ```

3. **PhpSpreadsheet Kontrolü:**
   GLPI genellikle bu kütüphaneyi içinde barındırır. Eğer Excel export sırasında hata alırsanız, kütüphanenin yüklü olup olmadığını şu komutla kontrol edin:
   ```bash
   composer show phpoffice/phpspreadsheet
   ```
   Eğer yüklü değilse, GLPI ana dizininde şu komutla yükleyin:
   ```bash
   composer require phpoffice/phpspreadsheet
   ```

4. **Eklentiyi Aktifleştirin:**
   - GLPI yönetim arayüzüne gidin: **Kurulum > Eklentiler**
   - **Ultron ITSM Effort Tracker** eklentisini bulun.
   - Önce "Kur" (Install), ardından "Etkinleştir" (Enable) butonuna tıklayın.

## Güncelleme
Eski bir sürüm üzerine kuruyorsanız, dosyaları değiştirdikten sonra eklentiyi devredışı bırakıp tekrar etkinleştirmeniz önerilir.

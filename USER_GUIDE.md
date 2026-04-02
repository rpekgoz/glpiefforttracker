# Ultron ITSM Effort Tracker - Kullanım Dökümanı

Bu döküman, teknisyenlerin biletlere efor girişi yapması ve yöneticilerin bu eforları nasıl raporlayacağını kapsar.

## Efor Girişi (Teknisyenler)

Eklenti, bilet (Ticket) süreçlerine iki noktada efor girişini zorunlu kılar:

### 1. Bilet Yanıtı (Follow-up) Ekleme
Bir bilete mesaj veya yanıt yazdığınızda, formun altında **"EFOR GİRİŞİ (ZORUNLU)"** alanı görünür.
- **Benim Harcadığım Süre:** Kendi eforunuzu saat ve dakika olarak girin.
- **Ek Kişi Sayısı:** Eğer başkası adına efor giriyorsanız veya beraber çalıştıysanız "Kendim + X Kişi" seçerek diğer kullanıcıları da listeye ekleyebilirsiniz.
- **Kısıtlama:** Hem saat hem dakika 0 (sıfır) olarak bırakılamaz. En az 15 dakika efor girilmelidir.

### 2. Bilet Çözümü (Solution) Ekleme
Bilete "Çözüm" eklendiğinde aynı kurallar geçerlidir. Çözümü eklemeden önce efor bilgisinin girilmesi zorunludur.

---

## Efor Raporlama (Yöneticiler)

### Bilet İçindeki Efor Sekmesi
Her biletin sol menüsünde **"Efor"** sekmesi bulunur. Burada o bilete dair girilen tüm eforların listesi yer alır.

### Şirket (Entity) Bazlı Kümülatif Rapor
Şirket bazlı toplam eforları görmek için:
1. En üstteki **Şirket (Entity)** menüsünden ilgili şirketi seçin.
2. Sol menüdeki **"Efor Raporu"** sekmesine tıklayın.
3. Filtreleme Alanları:
   - **Tarih Aralığı:** Bu ay, geçen ay veya özel tarih aralığı.
   - **Teknisyen Filtresi:** Belirli bir çalışanın eforları.
   - **Kategori Filtresi:** Bilet kategorisine göre eforlar.
   - **Alt Şirketleri Dahil Et (Recursive):** Root entity seçiliyse, tüm alt şirketlerin verilerini kümülatif olarak listeler.

### PDF Raporu Alma
"PDF Raporu Al" butonuna tıkladığınızda:
- Rapor **Yatay (Landscape)** formatta üretilir.
- İlk sayfada istatistiksel grafikler yer alır.
- Diğer sayfalarda detaylı tablo (Talep Eden, Şirket, Kategori vb. tüm bilgilerle) sunulur.
- Rapor alt biletleri de kapsayarak tek satırda **kümülatif toplam** gösterir.

### Excel (XLSX) Export
"XLSX Export" butonu ile verileri daha detaylı analiz etmek için Excel formatında indirebilirsiniz. Excel çıktısı satır bazlı kümülatif (birleştirilmiş) veriler sunar.

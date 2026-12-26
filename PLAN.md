# Ana Firma → Sözleşme/İhale Bazlı Çalışma Yapısına Geçiş

## Durum (2026-12-26)

- **Uygulama başlamadı.** `aktif_sozlesme_id`, kapsam yardımcısı ve operasyon tablolarında `sozlesme_id` yok; `sozlesme_id` yalnız dört hakediş tablosunda var. Canlı ortam kontrol edilmedi.
- Plan 2026-10-22'de yazıldı; bu sürümde sonradan eklenen modüller (Ek A.7), yeni bulgular (Ek E) ve aşama çıkış koşulları (Ek F) eklendi.
- **Kararlar:** Aparat, mahalle, bordro parametreleri ve personel hareketleri 2026-12-26'da karara bağlandı (Ek B-10). Açık karar kalmadı.
- **Envanter:** Yerelde 2026-12-26'da yeniden sayıldı (Ek A.8). Canlı sayımı 1. aşama scriptinden önce yapılacak.

## Özet

- `firmalar`, Ersan Elektrik ve Meta Yapı gibi gerçek tüzel kişileri temsil etmeye devam edecek.
- Mevcut “Sözleşme Dönemi” kavramı kaldırılarak her operasyon alanı doğrudan bir `Sözleşme/İhale` kaydına bağlanacak.
- Maraş 2025, Maraş 2026, Bursa 2027 ve Adana 2027 gibi işler aynı ana firma altında, tarihleri çakışabilen ve eşzamanlı aktif sözleşmeler olacak.
- Mevcut `hakedis_sozlesmeler` tablosu sözleşme/ihale ana kaydı olarak kullanılacak; ikinci bir iş/proje tablosu oluşturulmayacak.
- Kullanıcı üst menüden tek bir aktif iş seçecek. Ana sayfa firma portföy özetini ve seçili işin operasyon istatistiklerini birlikte gösterecek.

## Veri ve Kapsam Mimarisi

- Oturum iki ayrı kapsam taşıyacak:
  - `firma_id`: Ana firma/organizasyon.
  - `aktif_sozlesme_id`: Seçili sözleşme/ihale.
- Dönem işlemleri tamamen iptal edilir: `sozlesme_donemleri`, `aktif_donem_id` ve `sozlesme_donem_id` kaldırılır, uyumluluk katmanı kurulmaz. Üst menüdeki dönem gösterimi ve dönem bazlı hâle getirilmiş ana sayfa verileri sözleşme bazlıya çevrilir.
- Sözleşmelerin tarihleri çakışabilecek; tek aktif dönem kısıtı kaldırılacak. Durumlar aktif, tamamlandı ve pasif olacak; taslak durumu yoktur, yeni sözleşme normal sözleşme gibi davranır.
- Sözleşme kaydında kısa ad/kod, işin adı, il/ilçe, idare, ihale numarası, sözleşme ve iş tarihleri ile dış servis profili bulunacak.
- KASKİ, ASKİ veya başka kurumlara ait servis adresi, firma kodu ve şifreli erişim bilgileri ana firmada değil sözleşme bazında tutulacak.
- Fatura ve evrak kayıtları yalnız ana firmaya ait olacak; sözleşmeyle ilişkilendirilmeyecek.
- Personel ana firmada tekil ana kayıt olarak kalacak ve tarih aralıklı çalışma kayıtlarıyla (`personel_calisma_gecmisi`) işe bağlanacak. Araç ve demirbaşlar sözleşme bazlıdır: her kayıt tek bir `sozlesme_id` taşır ve sözleşmeler arası aktarımla taşınır (Ek D-4, D-8).
  - Bir personel aynı tarihte yalnız bir işe atanabilecek.
  - İş değişiminde eski atama kapatılıp yeni atama başlatılacak.
  - Tarih çakışması sunucu tarafında transaction içinde reddedilecek.
- Bordro, puantaj, izin ve personel talepleri seçili sözleşme/ihale kapsamında yürütülecek.
- Operasyon tablolarına doğrudan `sozlesme_id` eklenecek. Yeni kayıtlarda yalnız tarihten sözleşme tahmini yapılmayacak.
- Ekip, bölge, iş türü, ücret ve operasyon parametreleri sözleşme bazlı olacak; gerçekten ortak tanımlar firma seviyesinde nullable sözleşme bağlantısıyla paylaşılabilecek.

## Uygulama ve Yetkilendirme

- “Dönem Tanımları” ekranı “Sözleşme / İhale Yönetimi” olarak yeniden tasarlanacak ve mevcut hakediş sözleşme formuyla birleştirilecek.
- Üst menü seçicisi kullanıcının erişebildiği sözleşmeleri gösterecek; tamamlanan işler geçmiş veri incelemesi için seçilebilecek ancak yeni operasyon kaydı alamayacak.
- Kullanıcı–sözleşme erişimi ayrı çoktan çoğa tabloyla tutulacak. Mevcut `Gate` yetkisi ile sözleşme erişimi birlikte doğrulanacak. Süper Admin oturum firmasındaki tüm sözleşmelere erişir; başka firmaların sözleşmelerine erişmez.
- Her API çağrısı sözleşmenin oturum firmasına ait olduğunu, silinmediğini ve kullanıcının erişimi bulunduğunu sunucuda kontrol edecek.
- Ana sayfada:
  - Firma genelinde aktif iş, personel, araç ve merkezi kayıt özetleri gösterilecek (Süper Admin dışındaki kullanıcılarda yalnız erişebildikleri sözleşmeler sayılır).
  - İşlem sayıları ve operasyon kartları yalnız `aktif_sozlesme_id` kapsamından üretilecek.
  - İş değiştirilince sözleşme ID’li cache anahtarları kullanılacak.
- Personel, araç, ekip, iş takip, rapor, hakediş, puantaj, bordro, izin, talepler, dış servis sorguları, yüklemeler ve dışa aktarımlar sözleşme ID’siyle filtrelenecek.
- Fatura ve evrak ekranları yalnız firma kapsamında kalacak; iş değişiminden etkilenmeyecek.
- Masaüstü, Mobil SPA ve Personel PWA aynı firma+sözleşme bağlamını ve aynı sunucu doğrulamasını kullanacak.
- Doğrudan URL, şifreli ID veya değiştirilmiş istekle başka işe ait kayıt erişimi reddedilecek.

## Geçiş ve Veri Taşıma

- Değişiklikler tekrarlanabilir, aşamalı SQL scriptleriyle yapılacak; önce nullable alanlar ve indeksler eklenecek.
- Firma 1’e ait mevcut KASKİ operasyonları, mevcut aktif KASKİ hakediş sözleşmesine bağlanacak.
- `firma_id = 0`, firma uyuşmazlığı veya açık biçimde eşlenemeyen kayıtlar otomatik taşınmayacak; migration raporunda düzeltilecek kayıt olarak listelenecek.
- Mevcut `sozlesme_donemleri` kayıtları (2 adet) dönüştürülmez; tablo ve bağımlılıkları kaldırılmadan önce salt okunur yedeği alınır. Yeni sözleşmeler Sözleşme / İhale Yönetimi ekranından normal sözleşme olarak girilir.
- Mevcut personel KASKİ sözleşmesine başlangıç çalışma kaydıyla bağlanacak; tarihler mevcut görev ve ekip geçmişlerinden üretilecek, belirsiz kayıtlar raporlanacak. Mevcut araçlar ve demirbaşlar doğrudan 1 nolu sözleşmeye bağlanacak.
- Bordro, izin, talep ve operasyon geçmişi kayıt tarihindeki personel atamasına göre doldurulacak. Birden fazla veya sıfır eşleşme sessizce atanmayacak.
- Operasyon tablolarında `sozlesme_id` doğrulandıktan sonra zorunlu yapılır; dönem alanlarının kaldırılması aynı sürümde, ayrı SQL scriptiyle yapılır.
- Son aşamada `sozlesme_donemleri`, `sozlesme_donem_id` (`hakedis_sozlesmeler`) ve `aktif_donem_id` bağımlılıkları kaldırılır; kaldırılacak kod noktaları Ek E-1'dedir.
- Her aşamada kayıt sayıları, toplam işlem sayıları ve mali toplamlar geçiş öncesi/sonrası mutabakat raporuyla karşılaştırılacak.

## Test Planı

- Aynı firma altında tarihleri çakışan Maraş, Bursa ve Adana işlerinin aynı anda aktif olabildiğini doğrula.
- İş değiştirildiğinde operasyon, personel, araç, bordro, izin, talep, hakediş ve rapor verilerinin birbirine karışmadığını doğrula.
- Fatura ve evrakların iş değişiminden etkilenmeden firma genelinde kaldığını doğrula.
- Personel ve aracın çakışan tarihlerde iki işe atanmasının reddedildiğini; tarihli transferin doğru çalıştığını doğrula.
- Kullanıcının yalnız atandığı işleri seçebildiğini ve başka işe doğrudan URL/API ile erişemediğini doğrula.
- Her dış servis sorgusunun seçili sözleşmenin servis profili ve tarih sınırlarıyla çalıştığını doğrula.
- Mobil SPA, Personel PWA ve masaüstünde aynı sözleşme kapsamının kullanıldığını doğrula.
- Migration’ın tekrar çalıştırılabilirliğini, mevcut KASKİ verilerinin tek sözleşmeye bağlandığını ve belirsiz kayıtların raporlandığını doğrula.
- Geçiş öncesi ve sonrası operasyon adetleri, bordro/hakediş tutarları ve personel/araç sayılarının mutabakatını doğrula.
- Dönem alanları kaldırıldıktan sonra kod tabanında `aktif_donem_id` ve operasyonel `sozlesme_donem_id` kullanımı kalmadığını doğrula (aylık bordro/hakediş dönemleri hariç).

## Varsayımlar

- Mevcut `hakedis_sozlesmeler` kaydı yeni yapının sözleşme/ihale ana kaydıdır.
- Kullanıcı aynı anda tek iş kapsamında çalışır; birleşik çoklu iş operasyon ekranı ilk sürümde olmayacaktır.
- Ana sayfa firma portföyünü ve seçili iş operasyonlarını birlikte gösterecektir.
- Personel ana firmada tekil tutulur ancak aynı tarihte yalnız bir işe atanabilir. Araç ve demirbaş sözleşme bazlıdır.
- Fatura ve evrak yalnız ana firma kapsamındadır.
- Bordro, puantaj, izin ve talepler iş bazlıdır.
- Tarihleri çakışan sözleşmelere izin verilir; kayıt sahipliği tarihten tahmin edilmez, açık `sozlesme_id` ile belirlenir.
- Tüm veriler, karşılaştırmalar ve raporlar tamamen sözleşme bazlıdır; sözleşmeler arası "devam" ilişkisi yoktur. İl bazında veri alınacak sayfalar daha sonra ayrıca belirlenecektir.
- Geçiş tamamlandığında `memory-bank/activeContext.md` ve `memory-bank/progress.md` güncellenecektir.

## Ek A — Tablo Envanteri ve Sınıflandırma

Kaynak: `ersantrc_personel` veritabanı, 188 tablo (yedek tablolar dahil). Satır sayıları 2026-10-22 tarihli yaklaşık değerlerdir; güncel sayım Ek A.8'dedir. Her tablo için karar: **S** = doğrudan `sozlesme_id` eklenecek, **P** = üst kayıttan miras (kendi kolonu eklenmez), **F** = firma düzeyinde kalır, **A** = tarih aralıklı atama ile bağlanır, **K** = karar bekliyor.

### A.1. Operasyon (S)

| Tablo | Satır | Not |
|---|---|---|
| yapilan_isler | ~18.000 | 353 kaydın `firma_id` değeri 0; otomatik taşınmaz, rapora yazılır |
| yapilan_isler_sorgu | 229 | |
| ihbarlar | 1.212 | `ihbar_atamalar`, `ihbar_fotograflari`, `ihbar_tarihce` → P |
| kacak_kontrol | 1.221 | `kacak_kontrol_fotograflari`, `kacak_sicil_eksik`, `kacak_teslim_takip` aynı kapsamda S |
| kesme_acma_islem | 0 | `kesme_acma_islem_foto`, `_gunlugu`, `_kontrol_durum`, `_uyari`, `_uyari_gerekce`, `_nobet_taslak` → P |
| kesme_acma_kontrol_madde, kesme_acma_kural_degeri | 12 / 62 | Parametre; sözleşme bazlı (S) |
| endeks_okuma | ~88.000 | `endeks_okuma_detay`, `_detay_dosya` → P. İndeks zorunlu |
| sayac_degisim | ~19.000 | İndeks zorunlu |
| ekip_gunluk_durum, ekip_mahalle_atama | 0 | S |
| nobetler, nobet_plani, nobet_ilce_plani, telefon_nobet | 573 / 34 / 15 / 36 | `nobet_degisim_talepleri`, `nobet_devir_kayitlari`, `nobet_bildirim_loglari` → P |
| personel_hareketleri | ~21.600 | S (Ek B-10d) |
| personel_fazla_mesaileri | 6 | S |
| puantaj_otomasyon_kilitleri | 0 | S |
| puantaj_mutabakat_donem | 0 | `sozlesme_id` eklenecek (yerelde `sozlesme_donem_id` kolonu artık yok). Alt tablolar (`_calisma`, `_fark`, `_guncel`, `_snapshot`) → P |
| mahalle, mahalle_mesaj | 99 / 0 | `mahalle` F, `mahalle_mesaj` S (Ek B-10b) |
| aparat_hareket, aparat_sayim, aparat_stok, aparat_tipleri, aparat_transfer | küçük | `aparat_tipleri` F, diğerleri S (Ek B-10a) |

### A.2. Bordro, izin, talep (S, kişi bazlı)

| Tablo | Satır | Not |
|---|---|---|
| bordro_donemi | 18 | `firma_id`, `baslangic_tarihi`, `bitis_tarihi` zaten var; `sozlesme_id` eklenecek ve dönem tarihleri sözleşme aralığına göre açılacak (Ek D-1) |
| bordro_personel | ~1.600 | `donem_id` üzerinden miras (P). Ay ortası transfer ve sözleşme bitişinde ayrı dönem satırları Ek D-1'de |
| bordro_parametreleri | 42 | F (Ek B-10c) |
| bordro_yayin, bordro_kapanis_arsiv | 3 / 0 | Snapshot ve mühür zinciri sözleşme bazlı sürdürülür |
| personel_izinleri, personel_izin_bakiyeleri, izin_onaylari | 1.628 / 0 / 934 | S; izin bakiyesi sözleşme geçişinde kesintisiz sürer (Ek C.6-2) |
| personel_talepleri | 245 | S |
| personel_avanslari, personel_kesintileri, personel_ek_odemeler | 97 / 4.248 / 8.158 | Bordro dönemi üzerinden P; sürekli ek ödemeler S |
| personel_icralari | 33 | F (personel borcu, işe bağlı değil) |
| personel_is_turu_ucretleri, is_turu_ucret_gecmisi | 11 / 413 | S (ücret sözleşme bazlı) |
| personel_calisma_gecmisi, personel_gorev_gecmisi, personel_ekip_gecmisi | 184 / 198 / 224 | Atama kaynağı olarak A tablosuna dönüştürülecek |

### A.3. Hakediş

| Tablo | Not |
|---|---|
| hakedis_sozlesmeler | Ana kayıt. Mevcut `sozlesme_donem_id` kolonu kaldırılacak |
| hakedis_donemleri, hakedis_kalemleri, hakedis_is_revizyonlari, hakedis_sure_uzatimlari | `sozlesme_id` zaten var |
| hakedis_miktarlari, hakedis_is_revizyon_kalemleri | `hakedis_donem_id` / revizyon üzerinden P |

### A.4. Personel, araç, envanter (A veya K)

| Tablo | Satır | Karar |
|---|---|---|
| personel | 182 | A: atama kaynağı mevcut `personel_calisma_gecmisi` (Ek C) |
| araclar | 86 | S: sözleşme bazlı; ayrı atama tablosu açılmaz. Sözleşmeler arası taşıma aktarımla yapılır (Ek D-4) |
| arac_zimmetleri, arac_km_kayitlari, arac_km_bildirimleri, arac_yakit_kayitlari, arac_servis_kayitlari, arac_bakim_kayitlari, arac_sigorta_kayitlari, arac_zimmet_fotograflari | 276 / 7.768 / 7.520 / 2.013 / 149 / 0 / 0 / 2.207 | S: kayıt işlendiği andaki aracın sözleşmesini taşır; aktarımdan sonra geçmiş kayıtlar eski sözleşmede kalır. Araç zimmeti aktarımda kapatılır |
| demirbas, demirbas_zimmet, demirbas_hareketler, demirbas_servis_kayitlari, demirbas_zimmet_fotograflari | 30.761 / 27.218 / 51.243 / 125 / 893 | S: demirbaş ve zimmetleri sözleşme bazlıdır. Mevcut kayıtlar 1 nolu sözleşmeye bağlanır. `demirbas_kategorileri` ortak tanım (nullable) |
| personel_giris_loglari, personel_canli_konumlari, personel_konum_istekleri | 78.988 / 97 / 6.360 | F (log); sorgu filtresi atamadan türetilir |

### A.5. Firma düzeyinde kalanlar (F)

faturalar, fatura_satirlari, fatura_tahsilatlari, efatura_*, evrak_takip, evrak_takip_ekleri, evrak_takip_onaylari, evrak_sablonlari, evrak_sablon_ekleri, cari, cari_hareketleri, kasalar, kasa_hareketleri, gelir_gider, gelir_gider_turu, manuel_giderler, firmalar, users, user_*, permissions, permission_policies, menus, settings, sgk_*, kep_*, uets_*, destek_*, bildirimler, bildirim_kuyrugu, push_subscriptions, duyurular, formlar, notlar, not_defterleri, gorevler, gorev_listeleri, rehber, system_logs, ai_agent_*, observer_session_logs, il, ilce, resmi_tatiller, icra_daireleri, tanimlamalar (karma; satır bazında nullable `sozlesme_id`, bkz. Ek B-5).

### A.6. Kapsam dışı / temizlik

`bak_20261009_sgk_calisma`, `bak_20261009_sgk_personel`, `perm_mig_bak_20261006_205757_*` (5 tablo), `temp_Table`. Migration'a dahil edilmeyecek; temizlik ayrıca değerlendirilecek.

### A.7. Plandan sonra eklenen veya listede olmayan tablolar

SQL scriptlerinden çıkarıldı.

| Tablo | Karar | Not |
|---|---|---|
| hakedis_kalem_kaynaklari | P | `kalem_id` üzerinden; otomatik miktar sorguları sözleşmeyle filtrelenmeli (Ek E-2) |
| aparat_otomatik_kirma, aparat_sayim_detay | S | Aparat stok ve hareketleriyle aynı kapsam (Ek B-10a) |
| bordro_odeme_belgeleri, bordro_yayin_revizyon | P | Bordro dönemi / yayını üzerinden |
| personel_calisma_saatleri | S | Çalışma saati işe göre değişebilir; devirde yeni sözleşme için yeniden girilir |
| personel_yillik_izin_manuel_hakedis | F | Kıdem ve izin personel bazında sürer (Ek C.6-2) |
| personel_tutanaklari | S | Tutanak, düzenlendiği tarihteki sözleşmeye bağlanır; bağlı evrak kaydı firmada kalır |
| personel_sozlesme_sablonlari, personel_karsilama_* | F | Ortak şablon ve mesajlar |
| arac_police_dosyalari, arac_ruhsat_paylasimlari | P | Araç üzerinden; güncel sözleşme erişimi doğrulanır |
| nobet_islem_gecmisi, talep_ai_on_analiz | P | Nöbet / talep üzerinden |
| maliyet_kalem_eslestirme, maliyet_ozel_kalem, maliyet_fatura_kalem | F | Fatura ve gider firma düzeyinde. Sözleşme bazlı maliyet raporu ilk sürümde yok |
| ik_* | F | İlan hangi iş için açıldıysa isteğe bağlı `sozlesme_id` sonradan eklenebilir |
| evrak_* (sevk, tarihçe, doğrulama, içerik şablonu), mobil_imza_islemleri, mobil_rozet_durumlari, gorev_liste_paylasimlari, dogum_gunu_bildirim_loglari, gelir_gider_excel_imports | F | |
| site_* | Kapsam dışı | Ayrı site veritabanında |
| faturalar_cari_id_yedek, tmp_aparat_personel_devir, yapilan_isler_yedek, yapilan_isler_export, endeks_okuma_purge_temp | Kapsam dışı | Yedek / geçici |

### A.8. Güncel sayım (yerel, 2026-12-26)

Yerel veritabanında 239 tablo/görünüm var. Sayılar silinmiş kayıtları da içerir ve yukarıdaki tablolardaki Ekim sayılarının yerine geçer. Canlı ayrıca sayılmalıdır.

| Alan | Kayıt |
|---|---|
| Operasyon | endeks_okuma 89.118, sayac_degisim 19.677, yapilan_isler 18.154, kacak_kontrol 3.392, ihbarlar 1.214, nobetler 579, personel_hareketleri 26.736 |
| Personel | personel 196, personel_calisma_gecmisi 199, personel_gorev_gecmisi 220, personel_ekip_gecmisi 256 |
| Bordro / izin / talep | bordro_donemi 19, bordro_personel 1.369, personel_ek_odemeler 10.850, personel_kesintileri 4.267, personel_izinleri 2.199, personel_talepleri 275 |
| Puantaj mutabakat | puantaj_mutabakat_donem 2, _calisma 496, _fark 29.252, _guncel 50.044, _snapshot 11.785 |
| Araç | araclar 86, arac_km_kayitlari 8.266, arac_km_bildirimleri 8.443, arac_yakit_kayitlari 4.597, arac_zimmetleri 294 |
| Demirbaş / aparat | demirbas 31.116, demirbas_zimmet 26.124, demirbas_hareketler 55.777, aparat_hareket 95, aparat_stok 20 |

**`firma_id` değeri 0 veya boş kayıtlar:** endeks_okuma 8.745, yapilan_isler 353, kacak_kontrol 7, arac_km_kayitlari 1, arac_servis_kayitlari 1, is_turu_ucret_gecmisi 340, tanimlamalar 1.203, bordro_parametreleri 20. İlk beşi otomatik taşınmaz, eşleşmeyen kayıt raporuna girer. Son üçünde boş değer ortak tanım olabilir; satırlar incelenmeden taşınmaz.

**Diğer kontroller:** Hakediş alt tablolarında yetim kayıt yok. Çalışma kaydı olmayan 3 personel var; elle düzeltilecek kayıt olarak raporlanır.

**Sayımda çıkan, daha önce sınıflandırılmamış tablolar:**

| Tablo | Karar |
|---|---|
| bordro_kapanis_arsiv_dokum, bordro_yayin_* (dokum, kuyruk, olay, talep, talep_ek, yanit) | P (bordro dönemi / yayını) |
| bordro_genel_ayarlar, bordro_vergi_dilimleri | F (bordro parametreleriyle aynı kural) |
| zimmet_devirleri, pwa_transfer_receipts | 1. aşamada yapısı incelenip demirbaş/aparat hareketine bağlanacak |
| arac_islem_loglari, personel_takip_aciklamalar | P (araç / personel hareketi) |
| dosyalar, dosya_*, izin_onay_seviyeleri, mesaj_log, sms_sablonlari, personel_bildirim_durumu | F |
| sql_gelir_gider, v_personel_demirbas_bakiye, v_zimmet_detay | Görünüm; demirbaş görünümleri 4. aşamada `sozlesme_id` ile yenilenir |
| personel_sifre_yedek_20261024 | Kapsam dışı; parola yedeği olduğundan silinmesi ayrıca değerlendirilmeli |

## Ek B — Envanterden Çıkan Bulgular ve Açık Kararlar

1. **Bordro ve puantaj bölünmesi (karara bağlandı).** Bordro kaydı `bordro_donemi` → `bordro_personel` zinciriyle kişi ve ay bazındadır. Personel ay ortasında işten işe geçerse seçenekler: (a) ay sonu atamasına göre tek sözleşmeye yazmak, (b) iki sözleşmede ayrı bordro satırı üretmek. **Karar verildi:** sözleşme bitişinde çıkış, yeni sözleşmede yeniden giriş yapılacağı için seçenek (b) uygulanır; bkz. Ek C.
2. **Mevcut sözleşme verisi (karara bağlandı).** `hakedis_sozlesmeler` içinde yalnız 1 nolu sözleşme kaldı (2 nolu kayıt kullanıcı tarafından silindi, 2026-10-22 itibarıyla doğrulandı). Mevcut KASKİ operasyon, personel, araç ve demirbaş verisi buna bağlanır. Migration öncesi silinen kayda bağlı yetim `hakedis_donemleri`, `hakedis_kalemleri` vb. kayıt olup olmadığı kontrol edilip raporlanır.
3. **Dönem tabloları.** `sozlesme_donemleri` içindeki 2 kayıt (1. Dönem 2025-11-03 → 2026-12-31 aktif, 2. Dönem 2026-11-05 → 2027-12-31 pasif) dönüştürülmez; dönem işlemleri iptal edildiği için tablo yedeklenip kaldırılır. 2. dönem için sözleşme gerekiyorsa kullanıcı normal sözleşme olarak girer.
4. **Firma izolasyonu eksik tablolar.** `faturalar`, `cari`, `kasalar`, `gelir_gider`, `bordro_personel`, `personel_izinleri`, `personel_talepleri`, `demirbas_hareketler` tablolarında `firma_id` kolonu yok; firma bağı üst kayıt üzerinden kurulmuş. Sözleşme erişim kontrolü bu tablolarda JOIN gerektirir. Her sorgu için model katmanında tek tip kapsam yardımcısı yazılacak.
5. **`tanimlamalar` tablosu (~2.400 satır).** Karma tanım deposu. Satırların hangi `grup` değerlerinin sözleşme bazlı, hangilerinin ortak olduğu ayrı bir listeyle çıkarılacak; ortak satırlarda `sozlesme_id IS NULL` koşulu tüm sorgularda tek yardımcıdan gelecek.
6. **Mevcut yarım çalışma (güncellendi).** `ActiveContractPeriod.php` ve dönem bağlayıcı `2026_10_22_*` scriptleri artık yok. Yerel veritabanında `sozlesme_donem_id` yalnız `hakedis_sozlesmeler` tablosunda (zorunlu, FK'li) kaldı; `puantaj_mutabakat_donem` içinde bulunmuyor. Bu kolonu oluşturan bir script depoda yok, canlıda olup olmadığı kontrol edilmeli. Kapsam yardımcısı `ActiveContractScope` 2. aşamada sıfırdan yazılır.
7. **Fatura–hakediş bağı.** `hakedis_donemleri.fatura_id` bağı korunur. Fatura firma düzeyinde kalır, hakediş sözleşme düzeyindedir; bu bağ faturanın hangi sözleşmeye ait olduğunu zaten gösterir ve ek kolon gerekmez.
8. **Yeni yetkiler.** "Sözleşme / İhale Yönetimi" ve "Sözleşme Erişimi" için `permission_key`, menü, politika ve Süper Admin / Firma Sahibi ataması (AGENTS.md §2) ayrı SQL scriptinde verilecek. Mevcut `tanimlamalar/donem-tanimlari` yetkisi yeni ekrana yönlendirilecek, eski yetki pasife alınacak.
9. **Uygulama sırası.** (1) Yeni tablolar ve nullable kolonlar, (2) kapsam yardımcısı ve oturum, (3) hakediş ve operasyon, (4) personel çalışma kayıtları, araç ve demirbaş sözleşme bağlantısı, (5) bordro, izin, talep, (6) mobil istemciler, (7) zorunlu kılma ve eski dönem bağımlılıklarının kaldırılması. Her aşama için rollback scripti ve öncesinde yedek alınacak. Aşama çıkış koşulları Ek F'dedir.
10. **Karara bağlananlar (kullanıcı onayı 2026-12-26).**
    - **a) Aparat:** Stok, hareket, sayım, transfer ve otomatik kırma sözleşme bazlı (S), aparat tipleri ortak (F). Gerekçe: demirbaşla aynı kural; personel devrinde üzerindeki aparat iade edilir veya aktarılır.
    - **b) Mahalle:** Mahalle listesi firma düzeyinde ortak (F), ekip–mahalle ataması ve mahalle mesajları sözleşme bazlı (S). Gerekçe: Maraş 2025 ve Maraş 2026 aynı mahalleleri kullanır, liste yeniden girilmez.
    - **c) Bordro parametreleri:** Ortak (F). Gerekçe: asgari ücret, SGK ve vergi değerleri yasal ve tarih aralıklıdır; işe göre değişen ücretler zaten ayrı tablolarda sözleşme bazlıdır.
    - **d) Personel hareketleri:** Giriş/çıkış dahil sözleşme bazlı (S). Gerekçe: puantaj bu kayıtlardan üretilir. Sözleşme, kayıt anındaki açık çalışma kaydından yazılır; geçmiş kayıtlar Ek C çalışma kayıtlarına göre doldurulur.

## Ek C — Personelin Sözleşme Bitişinde Çıkış ve Yeni Sözleşmede Yeniden Giriş

Karar: Personel sözleşme bitiş tarihinde işten çıkış yapılır, yeni sözleşmede yeniden işe başlatılır. Personel ana kaydı (`personel`) tekil kalır; her sözleşmedeki çalışma süresi ayrı bir çalışma kaydıdır.

### C.1. Veri modeli
- Mevcut `personel_calisma_gecmisi` (MyISAM motorunda; transaction ve FK için önce InnoDB'ye çevrilecek, ayrı SQL scriptiyle) (`ise_giris_tarihi`, `isten_cikis_tarihi`, `isten_ayrilis_nedeni`, `sgk_yapilan_firma`, `personel_sinifi` vb.) zaten bir personelin birden fazla giriş/çıkışını tutuyor (184 kayıt, 176 personel). Ayrı bir atama tablosu açılmayacak; bu tablo atama kaynağı olacak.
- Tabloya `sozlesme_id` (nullable → doğrulamadan sonra zorunlu), `silinme_tarihi` ve `is_active` eklenecek. Her çalışma kaydı tek bir sözleşmeye bağlıdır.
- Kural: aynı personelin tarihleri çakışan iki çalışma kaydı olamaz. Doğrulama sunucuda, transaction içinde ve personel satırı `FOR UPDATE` ile kilitlenerek yapılır.
- `personel.ise_giris_tarihi` / `isten_cikis_tarihi` alanları, en güncel çalışma kaydının özeti olarak model katmanında senkron tutulur; doğrudan düzenlenmez.
- **Uyum (2026-12-26):** `personel.izin_hakedis_baslangic_tarihi` 28 Kasım'da eklendi. Yıllık izinde bu alan doluysa öncelikli kalır, boşsa `ilk_ise_giris_tarihi` kullanılır; kıdem her zaman `ilk_ise_giris_tarihi` ile hesaplanır.
- `personel` tablosuna `ilk_ise_giris_tarihi` (date) eklenir. Değer personelin ilk çalışma kaydının giriş tarihidir; devirlerde değişmez, yalnızca yetkili düzeltmeyle değiştirilir. Kıdem ve yıllık izin hakedişi bu alandan hesaplanır. `ise_giris_tarihi` ise güncel sözleşmedeki giriş tarihini gösterir.
- Mevcut kayıtlar için ayrı SQL scriptiyle geri doldurma yapılır: `ilk_ise_giris_tarihi` = personelin `personel_calisma_gecmisi` içindeki en eski `ise_giris_tarihi`; çalışma kaydı yoksa `personel.ise_giris_tarihi`. İkisi de boşsa kayıt listelenir, tahmin edilmez.
- Personel formunda ve detay sayfasında alan `App\Helper\Form` ile gösterilir; yalnızca yetkili kullanıcı düzenleyebilir ve her değişiklik loglanır.
- Çıkışta kapatılacak personel bağlı kayıtlar (hepsi çıkış tarihiyle kapatılır, silinmez):
  - `personel_ekip_gecmisi`: açık ekip kodu ve ekip şefliği satırı.
  - `personel_gorev_gecmisi`: açık görev, departman ve maaş durumu satırı.
  - `personel.ekip_no` ve `personel.ekip_bolge`: güncel alanlar boşaltılır; yeni sözleşmede yeniden atanır.
  - `ekip_mahalle_atama`, `nobet_plani`, `nobet_ilce_plani`, `telefon_nobet`: çıkış tarihinden sonraki açık planlar kaldırılır veya yeni sözleşmeye taşınmak üzere listelenir.
  - Mobil SPA ve Personel PWA oturumları ile cihaz kayıtları kaynak sözleşme kapsamında geçersiz kılınır; yeni giriş yeni sözleşme kapsamıyla açılır.

### C.2. Sözleşme Kapanış / Personel Devri akışı
- Otomatik çalışmaz; yetkili kullanıcı Sözleşme / İhale Yönetimi ekranından "Personel Devri" sihirbazını çalıştırır.
  1. Kaynak sözleşme ve hedef sözleşme seçilir. Hedef sözleşme aktif olmalı ve aynı firmaya ait olmalıdır; taslak durumu yoktur.
  2. Kaynak sözleşmede açık çalışma kaydı olan personel listelenir; devredilecekler işaretlenir. Devredilmeyenler için normal çıkış gerekçesi girilir.
  3. Çıkış tarihi varsayılan olarak kaynak sözleşmenin bitiş tarihi, yeniden giriş tarihi hedef sözleşmenin başlangıç tarihidir. İkisi de değiştirilebilir; aralarındaki boşluk uyarı olarak gösterilir.
  4. Hedef sözleşmedeki ekip kodu, görev ve maaş durumu her personel için sihirbazda belirlenir; boş bırakılırsa personel "atama bekliyor" durumunda yeni sözleşmeye girer ve ekip gerektiren işlemlerde seçilemez.
  5. Onayda tek transaction içinde: eski çalışma kaydı kapatılır (`isten_ayrilis_nedeni` = "Sözleşme sonu / devir"), C.1'deki bağlı ekip, görev ve plan kayıtları kapatılır, yeni çalışma kaydı ve yeni ekip/görev satırları açılır, log yazılır. Biri başarısızsa hiçbiri uygulanmaz.
- Sözleşme bitiş tarihi geçmiş ve açık personeli kalan sözleşmeler için sistem uyarı gösterir; çıkışı kendisi yapmaz.
- Tamamlandı durumuna geçiş, açık çalışma kaydı kalan sözleşmede engellenir (devir veya çıkış yapılmadan sözleşme kapatılamaz).

### C.3. Bordro, puantaj, izin etkisi
- Çıkış ay sonuna denk gelmiyorsa o ay iki bordro satırı oluşur: eski sözleşmede çıkış tarihine kadar, yeni sözleşmede giriş tarihinden itibaren. Gün bazlı hesaplar her sözleşmede kendi aralığının kesişimiyle yapılır (AGENTS.md §6 mantığı). Her satır kendi sözleşmesinin snapshot'ıdır (AGENTS.md §5.1).
- Kümülatif vergi matrahı firma bazında yıl içi okunur (Ek D-2). Aynı firmadaki sözleşmeler arasında kesintisiz devam eder; SGK gün sayısı personel bazında ay içinde 30 günü aşamaz.
- Yeni giriş, kayıt olarak yeni işe giriş sayılsa da kıdem ve yıllık izin süreklilik gösterir (karar C.6-2). İzin hakediş tarihi `ilk_ise_giris_tarihi` alanından hesaplanır; yeni sözleşme izin bakiyesini sıfırlamaz. 
- Eski sözleşmede kalan açık kayıtlar (onaylanmamış izin, bekleyen talep) çıkış anında bloklayıcı olarak listelenir; sonuçlandırılmadan çıkış yapılamaz.

### C.4. Taşınan ve taşınmayan kayıtlar
| Kayıt | Davranış |
|---|---|
| Geçmiş puantaj, bordro, izin, talep | Eski sözleşmede kalır, değişmez |
| İzin bakiyesi | Personel bazlı süreklilik; devir kaydı log'lanır |
| Avans bakiyesi, icra | Personel bazlı; sözleşmeden bağımsız devam eder |
| Sürekli ek ödeme / kesinti | Eski sözleşmede `bitis_donemi` ile kapatılır; yeni sözleşmede devam edecekler yeniden tanımlanır |
| Araç, demirbaş ve personel zimmeti | Devirde açık zimmetler çıkış tarihiyle kapatılır (iade kaydı); yeni sözleşmede yeniden zimmet verilir. Demirbaş sözleşme bazlı olduğundan devredilecek demirbaşlar sihirbazda seçilir ve `demirbas_hareketler` içinde sözleşmeler arası transfer hareketi yazılır; seçilmeyenler kaynak sözleşmede kalır |
| Belgeler (evrak, sözleşme PDF) | Personel bazlı kalır |
| SGK işe giriş / çıkış bildirgesi | Çıkış bildirgesi kaynak sözleşmenin, giriş bildirgesi hedef sözleşmenin SGK işyeri sicil numarasıyla hazırlanır (Ek D-3); gönderim SGK modülünden yapılır |

### C.5. Yetki ve log
- Yeni yetki: "Personel Devri" (`permission_key`, menü, politika ve Süper Admin / Firma Sahibi ataması AGENTS.md §2'ye göre, ayrı SQL scriptinde).
- Her devir, çıkış ve giriş için kullanıcı, tarih, kaynak/hedef sözleşme ve personel listesiyle log yazılır. Toplu işlem tek bir devir kimliğiyle gruplanır; geri alma yerine "devri iptal" işlemi yalnız kaynak sözleşme dönemi açıkken ve hedefte bordro oluşmamışsa yapılabilir.

### C.6. Kararlar
1. **Boşluk olabilir.** Çıkış ve yeniden giriş arasında gün boşluğu serbesttir; sihirbaz boşluk gün sayısını gösterir, engellemez. Boşluk günlerinde bordro, puantaj ve SGK günü üretilmez. Boşluk, yıllık izin ve kıdem sürekliliğini bozmaz (madde 2).
2. **Yıllık izin ve kıdem süreklilik gösterir.** İzin hakedişi ve izin bakiyesi `ilk_ise_giris_tarihi` üzerinden kesintisiz sürer; yeni sözleşme bakiyeyi sıfırlamaz.
3. **Kümülatif vergi matrahı firma bazında devam eder.** Personelin yıl içindeki matrahı, çalıştığı firma bazında hesaplanır; aynı firmadaki sözleşme geçişi matrahı sıfırlamaz, personel başka firmaya geçtiğinde yeni firmada yalnız o firmadaki çalışması esas alınır (Ek D-2).
4. **Tazminat ödenmez, kıdem yeni sözleşmeye aktarılır.** Devir çıkışında kıdem veya ihbar tazminatı hesaplanmaz ve çıkış bordrosunda tazminat kalemi üretilmez. Kıdem süresi `ilk_ise_giris_tarihi` ile kesintisiz devam eder; ayrı bir tazminat başlangıç alanı tutulmaz.
   - Devir çıkışı, `isten_ayrilis_nedeni` içinde ayrı bir "Sözleşme sonu / devir (kıdem aktarımlı)" kodu ile kaydedilir. Bu kod tazminat hesaplama ve raporlarında bu çıkışın tazminat doğurmadığını gösterir.
   - Devredilmeyen, normal çıkış yapılan personelde tazminat süreci mevcut kurallarla yürür; bu plan onu değiştirmez.
   - Kullanılmamış yıllık izin günleri çıkışta ücretlendirilmez, bakiye olarak yeni sözleşmeye aktarılır (madde 2).
   - Devirde personelin yazılı onayı ve kıdem aktarım belgesi `personel_evraklar` altında saklanır; belge yüklenmeden devir tamamlanmaz.

### C.7. Test
- Devir sonrası aynı personelin yalnız bir açık çalışma kaydı, yalnız bir açık ekip ve görev satırı olduğunu doğrula.
- Devirde `ilk_ise_giris_tarihi` değerinin değişmediğini; geri doldurma scriptinin tekrar çalıştırılabildiğini ve belirsiz kayıtları raporladığını doğrula.
- Çıkış sonrası eski sözleşme ekibine ait planda personelin görünmediğini doğrula.
- Ay ortası devirde iki bordro satırının, kesişim günlerinin ve toplam tutarın doğru olduğunu doğrula.
- Kümülatif matrah ve izin bakiyesinin sözleşme geçişinde korunduğunu doğrula.
- Açık talebi olan personelin devrinin bloklandığını doğrula.
- Devir transaction'ının yarıda kesildiğinde hiçbir kaydı değiştirmediğini doğrula.
- Başka firmanın sözleşmesine devir isteğinin reddedildiğini doğrula.
- Boşluklu devirde boşluk günlerinde bordro/SGK günü üretilmediğini ve izin bakiyesinin kesintisiz sürdüğünü doğrula.
- Devir çıkışında tazminat kaleminin üretilmediğini, kıdem ve izin bakiyesinin yeni sözleşmeye aktarıldığını ve onay belgesi olmadan devrin tamamlanmadığını doğrula.

## Ek D — Bordro Dönemi, Matrah, SGK, Araç, Dış Servis ve Bütünlük Kuralları

### D-1. Bordro tamamen sözleşme bazlı
- Bordro dönemi sözleşme başına açılır: `bordro_donemi.sozlesme_id` eklenir; `(sozlesme_id, baslangic_tarihi, bitis_tarihi)` benzersizdir ve tarihleri çakışan iki dönem aynı sözleşmede açılamaz.
- Dönem açılırken başlangıç ve bitiş tarihi kullanıcıdan alınır. Varsayılan değer ayın ilk/son günüdür ve sözleşme aralığıyla kesiştirilir (sözleşme ayın 15'inde bitiyorsa bitiş 15, ay ortasında başlıyorsa başlangıç o gün). Kullanıcı tarihleri düzeltebilir ama sözleşme aralığının dışına çıkamaz; çıkış sunucuda reddedilir.
- Bordro hesabı (gün sayısı, fiilî gün, asgari net oranı, yemek yardımı günlük limit hesabı) dönemin kendi tarih aralığına göre yapılır; 15 günlük dönemde 15 gün esas alınır.
- Personel ay içinde iki sözleşmede çalıştıysa iki ayrı bordro satırı oluşur; her satır kendi sözleşmesinin snapshot'ıdır.
- AGENTS.md §5 gereği bu çalışmadan önce `docs/BORDRO_HESAPLAMA_KURALLARI.md` güncellenir ve liste–detay–kayıt çıktılarının aynı olduğu doğrulanır. Bu belge güncellenmeden bordro aşaması başlamaz.
- Doğrulama: aynı personelin aynı takvim ayında tüm sözleşmelerdeki SGK günü toplamı 30'u aşamaz; aşan dönemler hesaplamada uyarı verir.

### D-2. Yıllık kümülatif matrah firma bazında
- Personelin yıl içi kümülatif gelir vergisi matrahı ve ilgili istisnalar `(firma_id, personel_id, yıl)` bazında tutulur ve okunur.
- Aynı firmadaki sözleşmeler arasında matrah devam eder. Personel başka firmaya geçerse yeni firmada o yılda yalnız o firmada çalıştığı süre esas alınır; önceki firmanın matrahı devredilmez.
- Mevcut `add_kumulatif_matrah_devir.sql` mekanizmasının bu kurala uygunluğu uygulama öncesinde incelenir.

### D-3. SGK işyeri sicil numarası
- SGK işyeri sicil numarası sözleşme bazında tutulur (`hakedis_sozlesmeler` içinde yeni alan). Bordro/SGK bildirgeleri, SGK sorguları ve devirdeki çıkış–giriş bildirgeleri ilgili sözleşmenin sicilini kullanır.
- `sgk_ws_tokens` ve `sgk_sorgu_onbellek` (şu an firma düzeyinde) sözleşme bazlı sicil ve kimlik bilgisiyle çalışacak şekilde sözleşmeye bağlanır. Şifreli bilgiler `.env` kaynaklı anahtarla saklanır, kodda varsayılan anahtar bulunmaz.
- SGK modülü Personel, Maaş, İcra, SGK, Bordro ayrımı gereği ayrı kalır.

### D-4. Araç aktarımı
- Araçlar sözleşme bazlıdır: `araclar` kaydı tek bir `sozlesme_id` taşır, ayrı atama tablosu açılmaz. Plaka ve ruhsat bilgisi araç kaydında tek kalır.
- Aktarım demirbaş aktarımıyla (D-8) aynı servisi ve kurgusunu kullanır: aynı araç kaydının `sozlesme_id` değeri hedef sözleşmeye güncellenir, yeni kayıt açılmaz. Araç aktarımı personel devri sihirbazındaki araç adımından veya ayrı "Araç Aktarımı" ekranından yapılır.
- Aktarım geçmişi yeni `arac_sozlesme_gecmisi` tablosuna yazılır (araç, kaynak ve hedef sözleşme, tarih, kullanıcı, açıklama); soft delete alanları AGENTS.md §1'e uygundur. Hareket tarihi hedef sözleşmenin tarih aralığında olmalıdır.
- Açık araç zimmeti aktarımda önce kapatılır (iade kaydı), hedef sözleşmede yeniden zimmet verilir; aynı transaction'da yapılır.
- Yakıt, servis, bakım, sigorta, km ve bildirim kayıtları işlendikleri sözleşmede kalır; aktarım geçmiş kayıtları değiştirmez. Araç raporları kayıt bazlı `sozlesme_id` ile filtrelenir.
- Kaynak ve hedef aynı firmaya ait olmalıdır; erişimsiz veya tamamlanmış/pasif hedefe aktarım reddedilir.
- Yeni yetki "Araç Aktarımı" (AGENTS.md §2 kuralları, ayrı SQL scripti) ve toplu işlem kimliğiyle log gerekir.
- Test: aktarımda araç sayısının ve geçmiş yakıt/km toplamlarının değişmediğini, açık zimmetin kapandığını, erişimsiz sözleşmeye aktarımın reddedildiğini ve yarıda kesilen işlemin hiçbir kaydı değiştirmediğini doğrula.

### D-5. Dış servis verisi (gün bazlı eşleştirme)
- Mevcut dış servis verileri Kahramanmaraş sözleşmelerine aittir. İçe aktarma sırasında kayıt, çekim tarihini kapsayan ve aynı servis profiline sahip sözleşmeye yazılır (örn. 22.10.2026'da çekilen veri, o tarihi kapsayan sözleşmeye).
- Eşleşme tam olarak tek sözleşmeye düşmelidir. Sıfır veya birden fazla sözleşme eşleşirse kayıt yazılmaz, olay loglanır ve kullanıcıya düzeltilecek kayıt olarak raporlanır; sessiz atama yapılmaz.
- Bu kural yalnız dış servis içe aktarımı için istisnadır; diğer tüm kayıtlarda `sozlesme_id` açık verilir.
- Geriye dönük çekimlerde hedef sözleşme kullanıcı tarafından açıkça seçilebilir.

### D-6. Veri bütünlüğü (FK)
- `hakedis_sozlesmeler` üzerinde `(id, firma_id)` benzersiz indeksi tanımlanır. `firma_id` kolonu bulunan tablolarda `(sozlesme_id, firma_id)` birleşik FK, bulunmayan tablolarda `sozlesme_id` basit FK eklenir. Silme `RESTRICT` olur; silmeler soft delete ile yürüdüğü için fiilî silme yapılmaz.
- Çalışma kaydı, atama ve bordro dönemi tablolarında FK için motorun InnoDB olması şarttır. Veritabanında MyISAM olan tablolar: `personel_calisma_gecmisi` (çalışma kaydı olarak kullanılacağı için InnoDB'ye çevrilecek), `il`, `ilce` (ortak tanım, FK dışı) ve `bak_20261009_sgk_calisma` (yedek, kapsam dışı).
- Migration, FK eklemeden önce mevcut kayıtlarda firma uyuşmazlığı ve yetim `sozlesme_id` bulunup bulunmadığını raporlar; temiz olmayan tabloya FK eklenmez.

### D-7. Personel PWA ve Mobil SPA
- Personel PWA'da sözleşme seçici yoktur; personelin kapsamı açık çalışma kaydındaki sözleşmeden türetilir. Sözleşme değişiminde personel yeni sözleşme kapsamını yeni bir alan gibi görür; işlem, ekip ve görev verileri yeni sözleşmeden başlar.
- Açık çalışma kaydı olmayan günlerde (boşluk) personel işlem yapamaz ve "aktif sözleşme yok" mesajı görür.
- PWA'da personel eski sözleşmeye ait belge veya bordro pusulası görmez; yalnız izinlerini görür. Gösterilen izin kayıtları ve işlem tarihleri aktif sözleşmenin tarih aralığıyla sınırlıdır; aralık dışı kayıt listelenmez ve aralık dışına yeni kayıt (izin talebi vb.) girilemez. Bu sınır sunucuda doğrulanır (AGENTS.md §2).
- Aynı sınır tüm istemcilerde geçerlidir: seçili sözleşmeye yazılan kayıtların tarihi sözleşmenin başlangıç–bitiş aralığının dışına çıkamaz.
- Mobil SPA kullanıcıları (yönetici) Süper Admin dışında yalnız erişimi olan sözleşmeleri görür ve sözleşme seçici sunucu kaynaklı yetki haritasından üretilir (AGENTS.md §2).

### D-8. Demirbaş aktarımı (sıfırdan girişsiz)
Telefon, SIM kart, yazıcı gibi demirbaşlar yeni sözleşmede yeniden tanımlanmaz; mevcut kayıt aktarılır. Aktarım yalnız personel devrine bağlı değildir, ayrı bir "Demirbaş Aktarımı" ekranıyla da yapılır; personel devri sihirbazındaki demirbaş adımı aynı servisi kullanır.

- **Tam aktarım (seri numaralı veya tek adetli demirbaş):** Aynı `demirbas` kaydının `sozlesme_id` değeri hedef sözleşmeye güncellenir. Kayıt, seri no, edinme bilgisi, fotoğraf ve geçmiş hareketleri korunur; yeni kayıt açılmaz.
- **Kısmi aktarım (miktarlı stok, örn. SIM kart, sarf):** `demirbas` kayıtları `miktar` ve `kalan_miktar` ile stok tuttuğu için kaynak kaydın `kalan_miktar` değeri düşer; hedef sözleşmede aynı kategori, marka, model ve adla türetilmiş kayıt otomatik oluşur ve kaynak kayda bağlanır (`kaynak_demirbas_id`). Kullanıcıdan yeniden veri girişi istenmez.
- **Görünürlük (karar):** Aktarılan demirbaş yalnız hedef sözleşmede listelenir; kaynak sözleşmenin demirbaş listesinde ve stok toplamlarında görünmez. Aktarım öncesi hareketleri (zimmet, iade, sarf, transfer) demirbaşın detayında korunur ve hedef sözleşmede de izlenebilir. Kısmi aktarımda kaynakta kalan miktar kaynak sözleşmede görünür. Araç kaydı da aynı şekilde yalnız hedef sözleşmede görünür; geçmiş yakıt, km ve servis kayıtları ise işlendikleri sözleşmenin raporlarında kalır (D-4).
- **Seçim:** Kategori (Telefon, SIM Kart, Yazıcı, Laptop vb.), lokasyon, durum ve seri no filtresiyle toplu seçim yapılır. Aktarım tarihi ve açıklama girilir.
- **Zimmetli demirbaş:** Açık zimmeti olan demirbaş, aktarımda önce zimmetten düşürülür (iade kaydı, aktarım tarihiyle); hedef sözleşmede yeniden zimmet verilir. Personel devrinde zimmetten düşme ve aktarım aynı transaction'da yapılır.
- **Hareket kaydı:** `demirbas_hareketler` içine sözleşmeler arası transfer hareketi yazılır (kaynak ve hedef sözleşme, miktar, tarih, kullanıcı). Mevcut `hareket_tipi` değerleri zimmet, iade ve sarf olduğundan "transfer" değeri ayrı SQL scriptiyle eklenir.
- **Kısıtlar:** Kaynak ve hedef aynı firmaya ait olmalıdır; kaynak ile hedef aynıysa veya hedef tamamlandı/pasif ise işlem reddedilir. Hareket tarihi hedef sözleşmenin tarih aralığında olmalıdır.
- **Yetki ve log:** "Demirbaş Aktarımı" için yeni yetki (AGENTS.md §2 kuralları, ayrı SQL scripti); her aktarım toplu işlem kimliğiyle loglanır. Kullanıcı yalnız erişimi olduğu kaynak ve hedef sözleşmeler arasında aktarım yapabilir.
- **Test:** Tam ve kısmi aktarımda toplam miktarın (kaynak + hedef) değişmediğini, geçmiş hareketlerin korunduğunu, zimmetli demirbaşın zimmetten düşüp aktarıldığını, erişimsiz sözleşmeye aktarımın reddedildiğini ve işlemin yarıda kesilince hiçbir kaydı değiştirmediğini doğrula.

### D-9. İleride eklenecek konular
- İl bazlı veri alınacak sayfaların listesi kullanıcıdan gelecek.
- Karşılaştırma ekranlarına ilişkin eklemeler kullanıcıdan gelecek.

## Ek E — 22 Ekim Sonrası Bulgular (2026-12-26)

1. **Kaldırılacak dönem kodu:** `App/Model/SozlesmeDonemModel.php`, `views/tanimlamalar/donem-tanimlari.php`, `views/tanimlamalar/api.php`, `views/firma-yonetimi/api.php`, `index.php`, `set-session.php`, `layouts/topbar.php`, `mobile-spa/public/api/auth.php`. `HakedisSozlesmeModel::ekle()` dönem alanını yalnız kolon varsa doldurur; kolon düşünce hata vermez, 7. aşamada bu blok silinir.
2. **Hakediş otomatik miktarı firma bazlı (yüksek risk).** `HakedisOtomatikMiktarModel::kaynakToplamlari()` endeks, kesme-açma, sayaç değişim ve kaçak kayıtlarını yalnız `firma_id` ve tarihle toplar. Aynı ay iki aktif sözleşme varsa aynı iş iki hakedişe de yazılır. 3. aşama bitmeden tarihleri çakışan ikinci sözleşmede otomatik miktar kullanılmamalıdır.
3. **Ana sayfa hedefleri.** `HakedisSozlesmeModel::operasyonHedefleri()` sözleşme tarihi en yeni aktif sözleşmeyi seçer; 2. aşamada `aktif_sozlesme_id` ile değiştirilir. O zamana kadar henüz başlamamış sözleşme "Pasif" tutulmalıdır.
4. **Önbellek anahtarları.** `views/home/api.php` ve `views/home/render_widgets.php` dosya önbellekleri ile tarayıcıdaki `dashboard_ops_v1_*` anahtarları yalnız firma/kullanıcı taşır; hepsine sözleşme ID'si eklenir.
5. **Sözleşme kopyalama hazır (2026-12-25).** Yeni ihale, mevcut sözleşmeden Kopyala ile açılabilir; kalemler ve otomatik miktar kaynakları taşınır. Hakediş, revizyon ve süre uzatımı kopyalanmaz. Kısa ad, il/ilçe, SGK sicili ve servis profili eklendiğinde kopyalama kuralı da güncellenir: şifreli servis bilgileri kopyalanmaz.
6. **2027 bordro modeli ("belirlenen ücret + günlük yemek").** Ayrı planı var, kodu yazılmadı. İkisi de `BordroPersonelModel` ve görev geçmişini değiştirir. Sıra: önce 2027 bordro modeli, sonra bu planın 5. aşaması. 5. aşama iki modeli de sözleşme aralığıyla kesiştirir; dönem başına tek ücret modeli kuralı sözleşme bazlı bordro döneminde de geçerlidir.
7. **Superadmin yetkisi (2026-12-22).** Süper Admin artık `Gate` yetkilerini otomatik geçmez. Firma içindeki tüm sözleşmelere veri erişimi vardır, ama sayfa ve işlem yetkisi rolünden gelir; kodda `|| Gate::isSuperAdmin()` yazılmaz.
8. **Zamanlanmış işler.** `cron/` altındaki nöbet hatırlatma, görev sonlandırma, araç KM hatırlatma, puantaj özel gün ve okuma HTÇ telafi işlerinde oturum yoktur; aktif sözleşmeleri tek tek dolaşmalı, `aktif_sozlesme_id` varsaymamalıdır.
9. **İstemci kapsamı.** 6. aşama Mobil SPA (`mobile-spa/`) ve Personel PWA'yı (`views/personel-pwa/`) kapsar. `api/mobile` uçlarını kullanan React Native prototipi yayına alınacaksa aynı kapsam doğrulaması oraya da eklenir.

## Ek F — Aşama Çıkış Koşulları

| Aşama | İçerik | Bitti sayılması için |
|---|---|---|
| 1 | Envanter yenileme, yeni tablolar, nullable `sozlesme_id`, eşleşmeyen kayıt raporu | Script iki kez hatasız çalışır; mevcut ekranların davranışı ve sayıları değişmez |
| 2 | `ActiveContractScope`, oturum, üst menü seçici, kullanıcı–sözleşme erişimi, önbellek anahtarları | Yetkisiz sözleşme URL ve API ile açılamaz; tek sözleşmede ana sayfa sayıları aynı kalır |
| 3 | Hakediş ve operasyon ekranları, dış servis içe aktarımı | Çakışan iki sözleşmede işler ve otomatik miktarlar karışmaz (Ek E-2) |
| 4 | Personel devri, araç, demirbaş ve aparat aktarımı | Ek C.7, D-4 ve D-8 testleri geçer |
| 5 | Bordro, puantaj, izin, talep | Ön koşul: 2027 bordro modeli tamam, `docs/BORDRO_HESAPLAMA_KURALLARI.md` güncel. Eski dönem tutarlarında fark 0,00 ₺ |
| 6 | Mobil SPA, Personel PWA, zamanlanmış işler | Masaüstüyle aynı kapsam ve aynı sayılar |
| 7 | `sozlesme_id` zorunlu, FK'ler, dönem yapısının kaldırılması | Yedek alınmış; kodda dönem kullanımı kalmamış (Ek E-1) |

1–2. aşamalar tek sözleşmeyle çalışan mevcut düzeni bozmaz. İkinci sözleşmede saha işi başlayacaksa 3. aşama o tarihten önce canlıda olmalıdır.

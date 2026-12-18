# RBarut33-DropAll

Bu depo, **Drupal CMS 2.3.1** kurulumunu kullanıcının kendi sunucusunda başlatmak için hazırlanmıştır.

## Kurulum

Sunucuda PHP 8.3 veya üzeri, Composer 2.9.8 veya üzeri ve Drupal'ın desteklediği bir MySQL/MariaDB veritabanı bulunmalıdır.

1. Depoyu sunucuya alın.
2. Depo dizininde terminal/SSH açın.
3. Kurulum betiğini çalıştırın:

```bash
chmod +x install-drupal-cms.sh
./install-drupal-cms.sh
```

Betiğin oluşturduğu Drupal CMS dizini `drupal-cms/`, web kökü ise `drupal-cms/web/` olur. Alan adınızın belge kökünü bu `web` dizinine yönlendirin.
4. Alan adınızı tarayıcıda açıp Drupal kurulum sihirbazını tamamlayın. Veritabanı bilgilerini ve yönetici hesabını kurulum sırasında kendiniz girin.

## Güvenli kurulum davranışı

Kurulum betiği mevcut `drupal-cms` dizinini silmez veya üzerine yazmaz. Dizin zaten varsa işlemi durdurur. Veritabanı oluşturmaz, mevcut dosyaları silmez ve yönetici parolası istemez.

## Sürüm

Kurulum, Composer üzerinden `drupal/cms:^2.3.1` sürümünü indirir. Drupal CMS çekirdek dosyaları kurulum sırasında Composer tarafından sunucuya alınır; bu depo kurulum betiğini ve dağıtım yönergelerini barındırır.

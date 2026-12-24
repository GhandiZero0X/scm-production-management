# Panduan Menjalankan PHPUnit Test Case (Admin, Warehouse & Production)

Struktur folder `tests/testing/` pada proyek CodeIgniter 4:

```text
tests/
└── testing/
    ├── README_TESTING.md
    ├── TestingSupport.php
    ├── admin/          (28 file PHPUnit sesuai ID Test Case Admin)
    │   ├── TC_D1_01_1Test.php
    │   ├── ...
    │   └── TC_SYS_08_3Test.php
    ├── warehouse/      (39 file PHPUnit sesuai ID Test Case Warehouse)
    │   ├── TC_D2_02_1Test.php
    │   ├── ...
    │   └── TC_D2_14_3Test.php
    ├── qc/             (27 file PHPUnit sesuai ID Test Case QC)
    │   ├── TC_D4_01_1Test.php
    │   ├── ...
    │   └── TC_D4_21_4Test.php
    └── delivery_order/ (17 file PHPUnit sesuai ID Test Case Delivery Order)
        ├── TC_D4_06_1Test.php
        ├── ...
        └── TC_D4_20_5Test.php
    └── production/     (32 file PHPUnit sesuai ID Test Case D3 Production)
        ├── TC_D3_01_1Test.php
        ├── ...
        ├── TC_BR17_1Test.php
        ├── TC_D3_14_1Test.php
        └── TC_D3_15_1Test.php
```

Label metode uji sama di spreadsheet test case, docblock tiap file
(`Tipe Uji` dan `@group`), dan panduan ini:

- **Black Box** memakai `@group blackbox`.
- **White Box** memakai `@group whitebox`.

Production (D3) mempunyai 32 test case, yaitu 28 Black Box dan 4 White Box
(`TC-D3-06-3`, `TC-D3-07-3`, `TC-D3-08-1`, dan `TC-D3-09-1`), sama dengan
sheet D3 - Production pada spreadsheet test case.

> **Prasyarat Autoload:** Namespace `"Tests\\Testing\\": "tests/testing/"` terdaftar pada `autoload-dev.psr-4` di `composer.json`. Jika baru meng-clone atau memindahkan file, jalankan `composer dump-autoload` terlebih dahulu.
>
> **Prasyarat Database:** Test case memeriksa skema dan data PostgreSQL hasil
> `php spark migrate --all` dan `php spark db:seed DatabaseSeeder`.
> `TestingSupport` memakai grup `tests` hanya bila `database.tests` di `.env`
> diarahkan ke PostgreSQL, selain itu memakai koneksi `default` aplikasi.
>
> **Catatan `--no-coverage`:** Gunakan flag `--no-coverage` jika PHP belum memiliki driver code coverage (Xdebug/PCOV), karena `phpunit.dist.xml` mengaktifkan `failOnWarning="true"`.

## Perintah Menjalankan PHPUnit

1. **Jalankan satu test case spesifik berdasarkan ID file:**
   ```bash
   php vendor/phpunit/phpunit/phpunit --no-coverage tests/testing/admin/TC_SYS_06_6Test.php
   php vendor/phpunit/phpunit/phpunit --no-coverage tests/testing/warehouse/TC_D2_02_4Test.php
   php vendor/phpunit/phpunit/phpunit --no-coverage tests/testing/production/TC_D3_01_1Test.php
   ```

2. **Jalankan berdasarkan kelompok uji (`@group`):**
   - **White Box (20 test):**
     ```bash
     php vendor/phpunit/phpunit/phpunit --no-coverage --group whitebox tests/testing
     ```
   - **Black Box (79 test):**
     ```bash
     php vendor/phpunit/phpunit/phpunit --no-coverage --group blackbox tests/testing
     ```
   - **White Box Production saja (4 test):**
     ```bash
     php vendor/phpunit/phpunit/phpunit --no-coverage --group whitebox tests/testing/production
     ```
   - **Black Box Production saja (28 test):**
     ```bash
     php vendor/phpunit/phpunit/phpunit --no-coverage --group blackbox tests/testing/production
     ```

3. **Jalankan semua test case per folder:**
   - **Admin (28 test):**
     ```bash
     php vendor/phpunit/phpunit/phpunit --no-coverage tests/testing/admin
     ```
   - **Warehouse (39 test):**
     ```bash
     php vendor/phpunit/phpunit/phpunit --no-coverage tests/testing/warehouse
     ```
   - **Production (32 test):**
     ```bash
     php vendor/phpunit/phpunit/phpunit --no-coverage tests/testing/production
     ```

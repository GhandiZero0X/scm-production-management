# Panduan Menjalankan PHPUnit Test Case (Admin & Warehouse)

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
```

> **Prasyarat Autoload:** Namespace `"Tests\\Testing\\": "tests/testing/"` terdaftar pada `autoload-dev.psr-4` di `composer.json`. Jika baru meng-clone atau memindahkan file, jalankan `composer dump-autoload` terlebih dahulu.
>
> **Catatan `--no-coverage`:** Gunakan flag `--no-coverage` jika PHP belum memiliki driver code coverage (Xdebug/PCOV), karena `phpunit.dist.xml` mengaktifkan `failOnWarning="true"`.

## Perintah Menjalankan PHPUnit

1. **Jalankan satu test case spesifik berdasarkan ID file:**
   ```bash
   php vendor/phpunit/phpunit/phpunit --no-coverage tests/testing/admin/TC_SYS_06_6Test.php
   php vendor/phpunit/phpunit/phpunit --no-coverage tests/testing/warehouse/TC_D2_02_4Test.php
   ```

2. **Jalankan berdasarkan kelompok uji (`@group`):**
   - **White Box (16 test):**
     ```bash
     php vendor/phpunit/phpunit/phpunit --no-coverage --group whitebox tests/testing
     ```
   - **Black Box (51 test):**
     ```bash
     php vendor/phpunit/phpunit/phpunit --no-coverage --group blackbox tests/testing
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

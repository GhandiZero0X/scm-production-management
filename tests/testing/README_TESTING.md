# Panduan Menjalankan PHPUnit Test Case (Admin & Warehouse)

Salin folder `testing/` ke dalam direktori `tests/` proyek CodeIgniter 4 Anda sehingga strukturnya menjadi:

```text
tests/
└── testing/
    ├── TestingSupport.php
    ├── admin/          (28 file PHPUnit sesuai ID Test Case Admin)
    │   ├── TC_SYS_06_1Test.php
    │   ├── ...
    │   └── TC_SYS_08_3Test.php
    └── warehouse/      (39 file PHPUnit sesuai ID Test Case Warehouse)
        ├── TC_D2_02_1Test.php
        ├── ...
        └── TC_D2_14_3Test.php
```

## Perintah Menjalankan PHPUnit

1. **Jalankan semua test case Admin:**
   ```bash
   php vendor/phpunit/phpunit/phpunit tests/testing/admin
   ```

2. **Jalankan semua test case Warehouse:**
   ```bash
   php vendor/phpunit/phpunit/phpunit tests/testing/warehouse
   ```

3. **Jalankan satu test case spesifik berdasarkan ID file:**
   ```bash
   php vendor/phpunit/phpunit/phpunit tests/testing/admin/TC_SYS_06_1Test.php
   php vendor/phpunit/phpunit/phpunit tests/testing/warehouse/TC_D2_02_3Test.php
   ```

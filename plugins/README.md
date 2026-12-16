# Plugin System

## Bagaimana membuat sebuah plugin?
Untuk membuat sebuah plugin, mohon ikuti beberapa aturan berikut ini agar 
plugin anda bisa berjalan dengan baik.

- Letakan plugin anda pada folder `<slims root>/plugins`
- Anda dapat meletakannya langsung pada directory tersebut atau didalam 
*subfolder*. Direkomendasikan membuat *subfolder* untuk setiap plugin yang anda
kembangkan untuk alasan kemudahan pengelolaan kode sumber (*source code*).
- Nama plugin harus berakhiran `.plugin.php`, contoh: `contoh_saja.plugin.php`.
- Tambahkan informasi plugin anda dengan format sebagai berikut ini, dan 
letakan pada bagian paling atas file:

```php
    /**
    * Plugin Name: Contoh Nama Plugin
    * Plugin URI: <isikan alamat url dari repository plugin anda>
    * Description: Deskripsi dari plugin anda
    * Version: 0.0.1
    * Author: Nama Anda
    * Author URI: <isikan url dari profil anda>
    */
```
- Saat ini ada 2 jenis plugin:
    1. Plugin yang berdiri sendiri sebagai sebuah menu.
    2. Plugin yang melakukan _hooking_ terhadap fitur yang sudah ada.

## Menu Plugin
Jenis plugin ini akan menambahkan submenu pada sebuah modul. Berikut ini contoh
meregistrasikannya:

```php
// get plugin instance
$plugin = \SLiMS\Plugins::getInstance();

// registering plugin in bibliography module
// Parameter 1 = nama module
// Parameter 2 = Text untuk menunya
// Parameter 3 = full path dari file yang akan digunakan
$plugin->registerMenu('bibliography', 'Label & Barcode', __DIR__ . '/index.php');

// atau 
\SLiMS\Plugins::menu('bibliography', 'Label & Barcode', __DIR__ . '/index.php');

// atau 
\SLiMS\Plugins::bibliography('Label & Barcode', __DIR__ . '/index.php');

// atau
/**
 * Jika anda perlu mendaftarkan banyak halaman anda bisa
 * membuat folder pages/ pada folder plugin anda.
 * 
 * # Penjelasan:
 * <plugin_anda>/pages/
 * - bibliography # sebagai nama modul
 * -- index.php # sebagai nama file yang akan didaftarkan
 * 
 * # atau 
 * - bibliography # sebagai nama modul
 * -- GRUP # sebagai nama grup
 * --- index.php # sebagai nama file yang akan didaftarkan
 * 
 * # atau jika anda ingin mengkelompokan dan mengurutkan
 * # posisi menu anda
 * - bibliography # sebagai nama modul
 * -- GRUP_<after|before>_<NAMA_GRUP_YG_SUDAH_ADA> # sebagai nama grup  contoh : GRUP_after_TOOLS
 * --- index.php # sebagai nama file yang akan didaftarkan
 */

\SLiMS\Plugins::registerPages();

# Jika halaman yang anda buat bukan pages/ maka sebutkan nama nya
\SLiMS\Plugins::registerPages('halaman/kustom/');
```

## Group Menu Plugin
Submenu yang ditambahkan dari plugin dapat dikelempokan. Berikut ini contoh 
untuk meregistrasikannya, pada contoh kali ini juga akan ditampilkan bagaimana 
meregistrasikan plugin dengan `static method`.

```php
use \SLiMS\Plugins;

Plugins::group('Nama Group', function() {
    Plugins::menu('nama_module', 'nama menu 1', '/path/dari/endpoint/pluginya/1.php');
    Plugins::menu('nama_module', 'nama menu 2', '/path/dari/endpoint/pluginya/2.php');
    Plugins::menu('nama_module', 'nama menu 3', '/path/dari/endpoint/pluginya/3.php');
});
```

Kelompok menu-menu ini juga dapat kita letakan sebelum atau setelah menu 
bawaan SLiMS. Sebagai contoh kita akan meletakan contoh menu plugin diatas 
setelah kelompok `Eksemplar` pada module `Bibliography`.

```php
Plugins::group('Nama Group', function() {
    # your code here
})->after(__('ITEMS'));
```

## Hooking Plugin
Jenis plugin ini akan berjalan saat sebuah fitur berada pada state tertentu.
Berikut ini contoh untuk meregistrasikannya:

```php
// get plugin instance
$plugin = \SLiMS\Plugins::getInstance();

// registering hook
// parameter 1 = tag hook
// parameter 2 = callback
$plugin->register('bibliography_on_delete', function () {});

// Registering Hook via handler class
// opsi 1
Plugins::use(\Namespace\Library\Anda::class)->for(function($plugins){
    // chain style
    // parameter 1 = tag hook
    // parameter 2 = method yang ada di \Namespace\Library\Anda::class
    $plugins->registerHook('bibliography_after_save', 'saveTo3rdPartyIndexer');
    // atau menggunakan static class
    Plugins::hook('bibliography_after_save', 'saveTo3rdPartyIndexer');
});
// opsi 2 (jika tidak digabungkan dalam satu closure pada metode for())
Plugins::use(\Namespace\Library\Anda::class);
$plugins->registerHook('bibliography_after_save', 'saveTo3rdPartyIndexer');
```
Berikut ini `tag hook` yang tersedia:

Parameter dikirim ke callback berdasarkan urutan (bukan nama key). Param yang
diawali `&` dikirim by reference sehingga bisa diubah oleh plugin.

- Modul bibliografi
    - `bibliography_init`: run on bibliography ready to go.
    - `bibliography_before_save`: run before bibliography data tobe saved. The 
    data will be save available in params.
    - `bibliography_after_save`: run after bibliography data saved 
    successfully. The data saved available in params.
    - `bibliography_before_update`: run before bibliography data tobe updated.
    The data will be update available in params.
    - `bibliography_after_update`: run after bibliography data updated 
    successfully. The data updated available in params.
    - `bibliography_before_delete`: run before data has been deleted.The data
    that will be deleted available in params.
    - `bibliography_after_delete`: run after data has been deleted. Bibliography
    ID available in param.
    - `advance_custom_field_data`: saat data custom field bibliografi akan
    disimpan. Param: `&$custom_data` (boleh diubah).
    - `advance_custom_field_form`: saat form custom field bibliografi dibuat.
    Param: `$form, &$js, $data`.
    - `bibliography_before_datagrid_output`: sebelum daftar bibliografi
    (datagrid) ditampilkan. Tanpa param.

- Modul Keanggotaan.
    - `membership_init`: run on membership ready to go.
    - `membership_before_save`: sebelum data anggota baru disimpan. Param: `$data`.
    - `membership_before_update`: run after member data before updated.
    - `membership_after_update`: run after member data after updated.
    - `membership_after_save`: run after new member data is created/saved.
    - `membership_before_delete` / `membership_after_delete`: sebelum/sesudah
    anggota dihapus. Param: `$member_id`.
    - `membership_custom_field_data`: saat data custom field anggota akan
    disimpan. Param: `&$custom_data` (boleh diubah).
    - `membership_custom_field_form`: saat form custom field anggota dibuat.
    Param: `$form, &$js, $data`.
    - `overduenotice_init`: sebelum e-mail pemberitahuan keterlambatan dikirim.
    Param: `$member` (objek `member`).
    - `duedate_init`: sebelum e-mail pengingat jatuh tempo dikirim. Param:
    `$member` (data anggota).
    - `membercard_theme_print`: saat kartu anggota dicetak dengan tema kustom.
    Param: `$member_datas`.

- Modul Sirkulasi.
    - `circulation_after_successful_transaction`: run after circulation 
    transaction is done.
    - `circulation_after_start_transaction`: setelah transaksi sirkulasi
    seorang anggota dimulai. Tanpa param.
    - `circulation_after_return`: setelah item dikembalikan. Param:
    `$loan_id, $member_id, $fines` (`$fines` = `false` bila tidak terlambat).
    Perpanjangan juga memicu hook ini karena item dikembalikan dulu.
    - `circulation_after_extend`: setelah pinjaman diperpanjang. Param:
    `$loan_id, $member_id, $due_date`.
    - `circulation_after_reserve`: setelah reservasi ditambahkan. Param:
    `$member_id, $biblio_id, $item_code`.
    - `circulation_after_reserve_delete`: setelah reservasi dihapus. Param:
    `$reserve_id, $item_code`.

- Modul Stock Take.
    - `stocktake_after_init`: setelah stock take dimulai. Param:
    `$stock_take_id, $data`.
    - `stocktake_after_item_checked`: setelah item ditandai ada (scan atau
    upload). Param: `$item_code`.
    - `stocktake_before_finish` / `stocktake_after_finish`: sebelum/sesudah
    stock take diselesaikan. Param: `$stock_take_id, $purge` /
    `$stock_take_id, $report_filename`.

- Modul Serial Control.
    - `serial_after_kardex_save`: setelah kardex disimpan. Param: `$serial_id`.
    - `serial_after_kardex_delete`: setelah kardex dihapus. Param: `$kardex_id`.

- Modul Sistem.
    - `system_before_config_save` / `system_after_config_save`: sebelum/sesudah
    konfigurasi sistem disimpan. Tanpa param.
    - `system_before_configform_printout`: sebelum form konfigurasi sistem
    ditampilkan, untuk menambah field. Param: `$form`.
    - `membercard_theme_init`: saat halaman tema kartu anggota dibuka. Tanpa
    param.
    - `membercard_theme_update`: setelah pengaturan tema kartu anggota
    disimpan. Param: `$data`.
    - `membercard_theme_customize`: saat tema kartu anggota dikustomisasi.
    Param: `$theme_dir`.

- Inti & tampilan admin.
    - `sysconfig_all_init`: setelah semua konfigurasi dan plugin dimuat (setiap
    request). Param: `&$sysconf` (boleh diubah).
    - `admin_session_after_start`: setelah sesi admin dimulai. Tanpa param.
    - `admin_after_module_loaded`: setelah modul dan menu admin dimuat. Param:
    `$current_module, &$module, &$main_menu, &$sub_menu`.
    - `admin_after_content_loaded`: setelah konten utama admin dibuat. Param:
    `$current_module, &$main_content`.
    - `module_main_menu_init`: saat daftar modul menu utama disusun. Param:
    `&$module_list`. Dipakai oleh `Plugins::module()`.

- OPAC & publik.
    - `before_content_load` / `after_content_load`: sebelum/sesudah konten
    OPAC dimuat. Param: `$opac`.
    - `comment_init`: saat daftar komentar koleksi dimuat. Param:
    `&$list_comment`.
    - `custom_reserve_notification`: saat anggota mengirim reservasi dari OPAC.
    Tanpa param.
    - `MEMBER_ON_VISIT`: saat anggota mengisi daftar kunjungan. Param: `$data`
    (data anggota).
    - `NON_MEMBER_ON_VISIT`: saat pengunjung non-anggota mengisi daftar
    kunjungan. Param: `$data`.
    - `fstream_all_before_download`: sebelum lampiran apa pun dibuka/diunduh.
    - `fstream_pdf_before_download` / `fstream_pdf_after_download`: lampiran
    PDF.
    - `fstream_img_before_download` / `fstream_img_after_download`: lampiran
    gambar.
    - `fstream_oth_before_download` / `fstream_oth_after_download`: lampiran
    jenis lain.
    - `fstream_vid_before_download` (tanpa param) / `fstream_vid_after_download`:
    lampiran video (streaming).

    Semua hook `fstream_*` yang ber-param menerima `$data` berisi `fileID`,
    `memberID`, `userID`, `biblioID`, dan `file_d` (data lampiran).

- API & OAI.
    - `custom_api_route`: untuk menambah route REST API v1. Param: `$router`.
    - `oai2_init`: saat endpoint OAI-PMH (`oai2.php`) dimulai. Tanpa param.

- Autentikasi (admin & anggota).
    - `auth_after_login`: login berhasil. Param: `$type` (`admin`|`member`),
    `$data`.
    - `auth_login_failed`: login gagal. Param: `$type, $error`.
    - `auth_before_logout`: sebelum sesi admin dihapus. Param: `$user_id`.

- Semua modul admin.
    - `admin_module_page_init`: setiap halaman di `admin/modules` selesai
    cek sesi. Param: `$module, $page`, mis. `'master_file', 'publisher.php'`.
    `$module` bernilai `null` untuk halaman di luar `admin/modules`.

- Data (semua modul yang menulis lewat `simbio_dbop`: master file, system,
serial, item, anggota, pinjaman, dll.)
    - `db_before_insert`: Param `$table, &$data` (data boleh diubah).
    - `db_after_insert`: Param `$table, $data, $insert_id`.
    - `db_before_update`: Param `$table, &$data, $criteria, $criteria_values`.
    - `db_after_update`: Param `$table, $data, $criteria, $affected_rows`.
    - `db_before_delete`: Param `$table, $criteria, $criteria_values`.
    - `db_after_delete`: Param `$table, $criteria, $affected_rows`.

    Setiap hook data juga dijalankan khusus per tabel dengan akhiran
    `.<nama_tabel>`, sehingga callback anda hanya dipanggil untuk tabel yang
    relevan. Hook `after` hanya berjalan bila query berhasil. Nilai `$data`
    bisa sudah di-escape oleh modul pemanggil. Penulisan data lewat `simbio_dbop` di
    dalam callback hook data tidak memicu hook data lagi (mencegah rekursi).

```php
use SLiMS\Plugins;

// hanya untuk tabel mst_publisher
Plugins::hook('db_after_insert.mst_publisher', function ($table, $data, $insertId) {
    // ...
});

// semua tabel, mis. untuk audit log
Plugins::hook(Plugins::DB_AFTER_DELETE, function ($table, $criteria, $affectedRows) {
    // ...
});

// lewati pembuatan payload mahal bila tidak ada plugin yang mendengarkan
if (Plugins::hasHook('nama_hook_anda')) {
    Plugins::run('nama_hook_anda', [hitungPayloadMahal()]);
}
```

Hook tidak memiliki biaya berarti bila tidak ada plugin yang mendengarkan.

Secara default plugin tidak akan aktif. Anda harus mengaktifkannya di menu 
`System -> Plugins`.

## Migration
Sebuah plugin mungkin membutuhkan sebuah table tersendiri atau menambahkan 
kolom pada table yang sudah ada. Untuk memudahkan dalam manajemen database 
jika ada peningkatan versi, maka tool ini dapat membantu anda.

Untuk melakukannya, anda hanya perlu menambahkan folder `migration` di dalam 
folder plugin anda. Kemudian membuat sebuah file class dengan pola nama 
`<versi-migration>_<nama-class>.php`. Class ini harus memiliki method `up` dan 
`down` atau untuk memudahkan anda dapat meng-extend abstract class 
`\SLiMS\Migration\Migration`.

Contoh `1_CreateReadCounterTable.php` merupakan file class migration dalam 
plugin `read_counter`.

```php
class CreateReadCounterTable extends \SLiMS\Migration\Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    function up() {...}

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    function down() {...}
}
```

Method `up` berisi kode untuk menjalankan migrasi dan method `down` untuk 
membalikannya. Sebagai contoh, method `up` berisi kode untuk membuat table 
`biblio` maka method `down` berisi kode untuk menghapus table `biblio`.

Berikut contoh struktur folder dari plugin `read_counter`:
- `read_counter`
    - index.php
    - read_counter_plugin.php
    - `migration`
        - 1_CreateReadCounterTable.php
        - 2_AddUIDColumn.php

-----------

# Plugin System - English version

## How to build a plugin?
To build a plugin, follow these rules in order to have a plugin to run without
problem.

- Place your plugin to `<slims root>/plugins` folder.
- Place your plugin within the folder or a folder within it.
- Make sure your plugin has `.plugin.php` for file name extension. For instance
  `example.plugin.php`.
- Also make sure to have additional information about your plugin, as follow 
and place it with comment at the top of the file.

```php
    /**
     * Plugin Name: Plugin name example
     * Plugin URI: <place here you plugin repository address>
     * Description: Your plugin description
     * Version: 0.0.1
     * Author: Your Name
     * Author URI: <place here url of your profile>
     */
```
- Currently, there are 2 (two) types of plugin:
    1. An independent plugin as part of a submenu.
    2. Plugin called _hooking_ to an existed feature.

## Menu Plugin
A submenu will be added on a module, with this kind of plugin.
How to register it is explain below:

```php
// get plugin instance
$plugin = \SLiMS\Plugins::getInstance();

// registering plugin in bibliography module
// Parameter 1 = Module's name
// Parameter 2 = Menu's text
// Parameter 3 = File's full path
$plugin->registerMenu('bibliography', 'Label & Barcode', __DIR__ . '/index.php');
```

## Hooking Plugin
This type of plugin will run over a feature under certain state.
Below is an example of registering it:

```php
// get plugin instance
$plugin = \SLiMS\Plugins::getInstance();

// registering hook
// parameter 1 = hook's tag
// parameter 2 = callback
$plugin->register('bibliography_on_delete', function () {});

// Registering Hook via handler class
// option 1
Plugins::use(\Your\Library\Namespace::class)->for(function($plugins){
    // chain style
    // parameter 1 = tag hook
    // parameter 2 = public method at \Namespace\Library\Anda::class
    $plugins->registerHook('bibliography_after_save', 'saveTo3rdPartyIndexer');
    // or use static class
    Plugins::hook('bibliography_after_save', 'saveTo3rdPartyIndexer');
});
// option 2 (if not combined in one closure in for() method)
Plugins::use(\Your\Library\Namespace::class);
$plugins->registerHook('bibliography_after_save', 'saveTo3rdPartyIndexer');
```
Available `tag hook` are:

Params are passed to the callback by position (not by key name). Params
prefixed with `&` are passed by reference, so a plugin may modify them.

- Bibliography module
    - `bibliography_init`: run on bibliography ready to go.
    - `bibliography_before_save`: run before bibliography data tobe saved. The 
    data will be save available in params.
    - `bibliography_after_save`: run after bibliography data saved 
    successfully. The data saved available in params.
    - `bibliography_before_update`: run before bibliography data tobe updated.
    The data will be update available in params.
    - `bibliography_after_update`: run after bibliography data updated 
    successfully. The data updated available in params.
    - `bibliography_before_delete`: run before data has been deleted.The data
    that will be deleted available in params.
    - `bibliography_after_delete`: run after data has been deleted. Bibliography
    ID available in param.
    - `advance_custom_field_data`: when bibliography custom field data is about
    to be saved. Param: `&$custom_data` (may be modified).
    - `advance_custom_field_form`: when the bibliography custom field form is
    built. Params: `$form, &$js, $data`.
    - `bibliography_before_datagrid_output`: before the bibliography list
    (datagrid) is printed. No params.

- Membership module.
    - `membership_init`: run on membership ready to go.
    - `membership_before_save`: before a new member is saved. Param: `$data`.
    - `membership_before_update`: run after member data before updated.
    - `membership_after_update`: run after member data after updated.
    - `membership_after_save`: run after new member data is created/saved.
    - `membership_before_delete` / `membership_after_delete`: before/after a
    member is deleted. Param: `$member_id`.
    - `membership_custom_field_data`: when member custom field data is about to
    be saved. Param: `&$custom_data` (may be modified).
    - `membership_custom_field_form`: when the member custom field form is
    built. Params: `$form, &$js, $data`.
    - `overduenotice_init`: before an overdue notice e-mail is sent. Param:
    `$member` (`member` object).
    - `duedate_init`: before a due date reminder e-mail is sent. Param:
    `$member` (member data).
    - `membercard_theme_print`: when member cards are printed with a custom
    theme. Param: `$member_datas`.

- Circulation module.
    - `circulation_after_successful_transaction`: run after circulation 
    transaction is done.
    - `circulation_after_start_transaction`: after a member's circulation
    transaction is started. No params.
    - `circulation_after_return`: after an item is returned. Params:
    `$loan_id, $member_id, $fines` (`$fines` is `false` when not overdue).
    Extending a loan also fires it, because the item is returned first.
    - `circulation_after_extend`: after a loan is extended. Params:
    `$loan_id, $member_id, $due_date`.
    - `circulation_after_reserve`: after a reservation is added. Params:
    `$member_id, $biblio_id, $item_code`.
    - `circulation_after_reserve_delete`: after a reservation is removed.
    Params: `$reserve_id, $item_code`.

- Stock Take module.
    - `stocktake_after_init`: after a stock take is initialized. Params:
    `$stock_take_id, $data`.
    - `stocktake_after_item_checked`: after an item is marked as existing
    (scan or upload). Param: `$item_code`.
    - `stocktake_before_finish` / `stocktake_after_finish`: before/after a
    stock take is finished. Params: `$stock_take_id, $purge` /
    `$stock_take_id, $report_filename`.

- Serial Control module.
    - `serial_after_kardex_save`: after kardex entries are saved. Param:
    `$serial_id`.
    - `serial_after_kardex_delete`: after a kardex entry is deleted. Param:
    `$kardex_id`.

- System module.
    - `system_before_config_save` / `system_after_config_save`: before/after
    the system configuration is saved. No params.
    - `system_before_configform_printout`: before the system configuration form
    is printed, to add fields. Param: `$form`.
    - `membercard_theme_init`: when the member card theme page is opened. No
    params.
    - `membercard_theme_update`: after member card theme settings are saved.
    Param: `$data`.
    - `membercard_theme_customize`: when a member card theme is customized.
    Param: `$theme_dir`.

- Core & admin shell.
    - `sysconfig_all_init`: after all configuration and plugins are loaded
    (every request). Param: `&$sysconf` (may be modified).
    - `admin_session_after_start`: after the admin session is started. No
    params.
    - `admin_after_module_loaded`: after the admin module and menus are loaded.
    Params: `$current_module, &$module, &$main_menu, &$sub_menu`.
    - `admin_after_content_loaded`: after the admin main content is built.
    Params: `$current_module, &$main_content`.
    - `module_main_menu_init`: when the main menu module list is built. Param:
    `&$module_list`. Used by `Plugins::module()`.

- OPAC & public.
    - `before_content_load` / `after_content_load`: before/after an OPAC
    content is loaded. Param: `$opac`.
    - `comment_init`: when the collection comment list is loaded. Param:
    `&$list_comment`.
    - `custom_reserve_notification`: when a member sends a reservation from the
    OPAC. No params.
    - `MEMBER_ON_VISIT`: when a member fills in the visitor counter. Param:
    `$data` (member data).
    - `NON_MEMBER_ON_VISIT`: when a non-member visitor fills in the visitor
    counter. Param: `$data`.
    - `fstream_all_before_download`: before any attachment is opened or
    downloaded.
    - `fstream_pdf_before_download` / `fstream_pdf_after_download`: PDF
    attachments.
    - `fstream_img_before_download` / `fstream_img_after_download`: image
    attachments.
    - `fstream_oth_before_download` / `fstream_oth_after_download`: other
    attachment types.
    - `fstream_vid_before_download` (no params) / `fstream_vid_after_download`:
    video attachments (streaming).

    Every `fstream_*` hook with params receives `$data` holding `fileID`,
    `memberID`, `userID`, `biblioID` and `file_d` (attachment data).

- API & OAI.
    - `custom_api_route`: to add REST API v1 routes. Param: `$router`.
    - `oai2_init`: when the OAI-PMH endpoint (`oai2.php`) starts. No params.

- Authentication (admin & member).
    - `auth_after_login`: successful login. Params: `$type`
    (`admin`|`member`), `$data`.
    - `auth_login_failed`: failed login. Params: `$type, $error`.
    - `auth_before_logout`: before the admin session is cleared. Param:
    `$user_id`.

- Every admin module.
    - `admin_module_page_init`: every page under `admin/modules`, after the
    session check. Params: `$module, $page`, e.g.
    `'master_file', 'publisher.php'`. `$module` is `null` for pages outside
    `admin/modules`.

- Data (every module writing through `simbio_dbop`: master file, system,
serial, item, member, loan, etc.)
    - `db_before_insert`: Params `$table, &$data` (data may be modified).
    - `db_after_insert`: Params `$table, $data, $insert_id`.
    - `db_before_update`: Params `$table, &$data, $criteria, $criteria_values`.
    - `db_after_update`: Params `$table, $data, $criteria, $affected_rows`.
    - `db_before_delete`: Params `$table, $criteria, $criteria_values`.
    - `db_after_delete`: Params `$table, $criteria, $affected_rows`.

    Each data hook is also fired scoped to its table with a `.<table_name>`
    suffix, so your callback only runs for the table you care about. `after`
    hooks only run when the query succeeded. `$data` may already be escaped
    by the calling module. Writes made through `simbio_dbop` inside a data
    hook callback do not fire data hooks again (prevents recursion).

```php
use SLiMS\Plugins;

// only for the mst_publisher table
Plugins::hook('db_after_insert.mst_publisher', function ($table, $data, $insertId) {
    // ...
});

// every table, e.g. for an audit log
Plugins::hook(Plugins::DB_AFTER_DELETE, function ($table, $criteria, $affectedRows) {
    // ...
});

// skip building an expensive payload when nobody is listening
if (Plugins::hasHook('your_hook_name')) {
    Plugins::run('your_hook_name', [buildExpensivePayload()]);
}
```

Hooks cost next to nothing when no plugin is listening.

By default, this plugin is inactive. You need to activate it in 
`System -> Plugins` menu.
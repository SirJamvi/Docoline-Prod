<?php

// ✅ PERBAIKAN: Cek session HANYA jika belum dimulai
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isLoggedIn = isset($_SESSION['username']) && !empty($_SESSION['username']);
$isAdmin = $isLoggedIn && (isset($_SESSION['state']) && $_SESSION['state'] === 'Admin');
$isOriginator = $isLoggedIn && (isset($_SESSION['state']) && $_SESSION['state'] === 'Originator');

// Jika tidak login, set mode public (read-only)
if (!$isLoggedIn) {
    // Public mode: Include header tanpa session check
    include('header_public.php');
} else {
    // Logged in mode: Include header normal
    include('header.php');
}

include 'koneksi.php';

$debugMode = isset($_GET['debug']) && $_GET['debug'] == '1';

if ($debugMode) {
    echo "<div class='alert alert-info'>";
    echo "<h4>🔍 DEBUG INFO - Server Configuration:</h4>";
    echo "<ul style='font-family:monospace; font-size:12px;'>";
    echo "<li><strong>DOCUMENT_ROOT:</strong> " . $_SERVER['DOCUMENT_ROOT'] . "</li>";
    echo "<li><strong>SCRIPT_FILENAME:</strong> " . $_SERVER['SCRIPT_FILENAME'] . "</li>";
    echo "<li><strong>PHP_SELF:</strong> " . $_SERVER['PHP_SELF'] . "</li>";
    echo "<li><strong>REQUEST_URI:</strong> " . $_SERVER['REQUEST_URI'] . "</li>";
    
    // Cek struktur folder
    $baseCheck = $_SERVER['DOCUMENT_ROOT'] . '/docs/documents';
    echo "<li><strong>Expected Base Dir:</strong> {$baseCheck}</li>";
    echo "<li><strong>Base Dir Exists:</strong> " . (is_dir($baseCheck) ? '✅ YES' : '❌ NO') . "</li>";
    
    // Cek subfolder PER
    $perCheck = $baseCheck . '/PER';
    echo "<li><strong>/docs/documents/PER/ Exists:</strong> " . (is_dir($perCheck) ? '✅ YES' : '❌ NO') . "</li>";
    
    // List files in PER folder (first 5)
    if (is_dir($perCheck)) {
        $files = array_slice(scandir($perCheck), 0, 7);
        echo "<li><strong>Sample files in /docs/documents/PER/:</strong><br>&nbsp;&nbsp;&nbsp;";
        echo implode('<br>&nbsp;&nbsp;&nbsp;', array_filter($files, function($f) { return $f != '.' && $f != '..'; }));
        echo "</li>";
    }
    
    // Tampilkan path yang akan di-generate
    echo "<li style='color:blue;'><strong>Generated URL format:</strong> documents/PER/filename.pdf (relatif dari documents.php)</li>";
    echo "<li style='color:green;'><strong>Full URL akan jadi:</strong> http://localhost/docs/documents/PER/filename.pdf</li>";
    
    echo "</ul>";
    echo "</div>";
}


/**
 * ✅ FINAL VERSION: Case-insensitive file search
 * Support untuk Linux production server
 */
function findDocumentPath($filename, $docType, $noDrf) {
    $scriptDir = dirname($_SERVER['SCRIPT_NAME']);
    $basePath = ($scriptDir !== '/' && $scriptDir !== '') ? $scriptDir : '';
    $docRoot = $_SERVER['DOCUMENT_ROOT'];
    $baseDocDir = $docRoot . $basePath . '/documents';
    
    // ===== SANITASI & NORMALISASI =====
    $filename = trim($filename);
    if (empty($filename)) {
        return $basePath . '/documents/';
    }
    
    // ✅ CLEANUP: Remove backslashes
    $filename = str_replace('\\', '/', $filename);
    
    // ✅ CLEANUP: Remove 'documents/' prefix (case-insensitive, handle multiple slashes)
    $filename = preg_replace('#^documents/+#i', '', $filename);
    
    // ✅ CLEANUP: Remove leading slashes
    $filename = ltrim($filename, '/');
    
    // ===== ✅ EXTRACT BASENAME (untuk cek di root folder) =====
    $basename = basename($filename); // "MIS22.pdf" dari "form/MIS22.pdf"
    
    // ===== CEK APAKAH SUDAH ADA EXTENSION =====
    $fileInfo = pathinfo($basename);
    $hasExtension = !empty($fileInfo['extension']) && 
                    in_array(strtolower($fileInfo['extension']), ['pdf', 'docx', 'doc', 'xlsx', 'xls', 'png', 'jpg', 'jpeg']);
    
    // ===== DEFINE EXTENSION VARIANTS =====
    if ($hasExtension) {
        $baseFilename = $fileInfo['filename'];
        $extensionVariants = ['', '.' . $fileInfo['extension'], '.' . strtoupper($fileInfo['extension'])];
        $filenameVariants = [$basename, $baseFilename];
    } else {
        // ✅ PRIORITASKAN file tanpa extension DULU
        $filenameVariants = [$basename];
        $extensionVariants = ['', '.pdf', '.PDF', '.docx', '.DOCX', '.doc', '.DOC', '.xlsx', '.XLSX'];
    }
    
    // ===== ✅ PRIORITY 1: CEK ROOT FOLDER documents/ DULU (file lama) =====
    foreach ($filenameVariants as $fileVariant) {
        foreach ($extensionVariants as $ext) {
            $testFilename = $fileVariant . $ext;
            $fullPath = $baseDocDir . '/' . $testFilename;
            
            // 1. EXACT MATCH di root
            if (file_exists($fullPath) && is_file($fullPath)) {
                return $basePath . '/documents/' . rawurlencode_path($testFilename);
            }
        }
    }
    
    // 2. CASE-INSENSITIVE SCAN di root folder (untuk Linux)
    $rootFiles = @scandir($baseDocDir);
    if ($rootFiles) {
        foreach ($filenameVariants as $fileVariant) {
            foreach ($extensionVariants as $ext) {
                $testFilename = $fileVariant . $ext;
                
                foreach ($rootFiles as $file) {
                    if ($file === '.' || $file === '..') continue;
                    if (is_dir($baseDocDir . '/' . $file)) continue;
                    
                    // ✅ CASE-INSENSITIVE COMPARE
                    if (strtolower($file) === strtolower($testFilename)) {
                        return $basePath . '/documents/' . rawurlencode_path($file);
                    }
                }
            }
        }
    }
    
    // ===== ✅ PRIORITY 2: CEK SUBFOLDERS (file baru) =====
    $possibleFolders = [
        $docType, strtolower($docType), strtoupper($docType),
        'WI', 'wi', 'Form', 'form', 'FORM', 'Procedure', 'procedure',
        'Monitor_Sample', 'monitor_sample', 'MS_&_ROHS', 'ms_&_rohs',
        'Manual', 'manual', 'MSDS', 'msds', 'PER', 'per', 'MISC', 'misc',
        'document', 'Document'
    ];
    
    foreach ($possibleFolders as $folder) {
        foreach ($filenameVariants as $fileVariant) {
            foreach ($extensionVariants as $ext) {
                $testFilename = $fileVariant . $ext;
                $testLocation = $folder . '/' . $testFilename;
                $fullPath = $baseDocDir . '/' . $testLocation;
                
                // 1. EXACT MATCH
                if (file_exists($fullPath) && is_file($fullPath)) {
                    return $basePath . '/documents/' . rawurlencode_path($testLocation);
                }
                
                // 2. CASE-INSENSITIVE SCAN di subfolder
                $dir = $baseDocDir . '/' . $folder;
                
                if (!is_dir($dir)) {
                    $folders = @scandir($baseDocDir);
                    if ($folders) {
                        foreach ($folders as $f) {
                            if ($f === '.' || $f === '..') continue;
                            if (!is_dir($baseDocDir . '/' . $f)) continue;
                            
                            if (strtolower($f) === strtolower($folder)) {
                                $dir = $baseDocDir . '/' . $f;
                                $folder = $f;
                                break;
                            }
                        }
                    }
                }
                
                if (!is_dir($dir)) continue;
                
                $files = @scandir($dir);
                if (!$files) continue;
                
                foreach ($files as $file) {
                    if ($file === '.' || $file === '..') continue;
                    if (is_dir($dir . '/' . $file)) continue;
                    
                    if (strtolower($file) === strtolower($testFilename)) {
                        return $basePath . '/documents/' . rawurlencode_path($folder . '/' . $file);
                    }
                }
            }
        }
    }
    
    // ===== STEP 3: RECURSIVE SCAN (last resort) =====
    if (function_exists('glob')) {
        foreach ($filenameVariants as $fileVariant) {
            foreach ($extensionVariants as $ext) {
                $searchPattern = $baseDocDir . '/' . $fileVariant . $ext;
                $matches = glob($searchPattern, GLOB_NOSORT);
                
                if (!empty($matches)) {
                    foreach ($matches as $match) {
                        if (is_file($match)) {
                            $relativePath = str_replace($baseDocDir . '/', '', $match);
                            return $basePath . '/documents/' . rawurlencode_path($relativePath);
                        }
                    }
                }
                
                $searchPattern = $baseDocDir . '/*/' . $fileVariant . $ext;
                $matches = glob($searchPattern, GLOB_NOSORT);
                
                if (!empty($matches)) {
                    foreach ($matches as $match) {
                        if (is_file($match)) {
                            $relativePath = str_replace($baseDocDir . '/', '', $match);
                            return $basePath . '/documents/' . rawurlencode_path($relativePath);
                        }
                    }
                }
            }
        }
    }
    
    // ===== ULTIMATE FALLBACK =====
    return $basePath . '/documents/' . rawurlencode_path(
        ($noDrf > 12967 ? $docType . '/' : '') . $filename
    );
}

/**
 * ✅ HELPER: URL-encode path components (preserve slashes)
 */
function rawurlencode_path($path) {
    $parts = explode('/', $path);
    $encoded = array_map('rawurlencode', $parts);
    return implode('/', $encoded);
}


// Ambil parameter
$type = isset($_GET['type']) ? trim($_GET['type']) : '';
$subtype = isset($_GET['subtype']) ? trim($_GET['subtype']) : '';

if (empty($type)) {
    echo "<div class='alert alert-danger'>Invalid document type</div>";
    exit;
}

// Load document types dan filter options
$jsonFile = __DIR__ . '/data/document_types.json';
$filterOptionsFile = __DIR__ . '/data/filter_options.json';

$docTypes = [];
$filterConfig = [];
$globalFilters = [];
$currentDocType = null;

// ===== AUTO-DETECT AVAILABLE DATABASE COLUMNS =====
$availableDbColumns = [];
$checkColumns = mysqli_query($link, "SHOW COLUMNS FROM docu");
if ($checkColumns) {
    while ($col = mysqli_fetch_assoc($checkColumns)) {
        $availableDbColumns[] = $col['Field'];
    }
}

if (file_exists($jsonFile)) {
    $docTypes = json_decode(file_get_contents($jsonFile), true);
    
    // Load global filters
    if (file_exists($filterOptionsFile)) {
        $globalFilters = json_decode(file_get_contents($filterOptionsFile), true);
    }
    
    // Cari document type yang sesuai
    foreach ($docTypes as $dt) {
        if (strcasecmp($dt['name'], $type) === 0) {
            $currentDocType = $dt;

            if (isset($dt['label']) && !empty($dt['label'])) {
                $displayTypeName = $dt['label'];
            }
            
            // Jika ada subtype, cari config di submenu
            if (!empty($subtype) && !empty($dt['submenu'])) {
                foreach ($dt['submenu'] as $sub) {
                    if (strcasecmp($sub['name'], $subtype) === 0) {
                        $filterConfig = isset($sub['filter_config']) ? $sub['filter_config'] : [];
                        break;
                    }
                }
            } else {
                // Gunakan config dari parent
                $filterConfig = isset($dt['filter_config']) ? $dt['filter_config'] : [];
            }
            break;
        }
    }
}

// Default filter config jika tidak ditemukan
if (empty($filterConfig)) {
    $filterConfig = [
        'section_dept' => true,
        'status' => true
    ];
}

// ============================================

// ✅ SORTING CONFIGURATION

// ============================================



/**

* Define kolom-kolom yang bisa di-sort beserta labelnya

*/

$sortableColumns = [

'no_doc' => 'No. Document',

'no_drf' => 'DRF',

'title' => 'Title',

'tgl_upload' => 'Date',

'no_rev' => 'Revision',

'process' => 'Process',

'section' => 'Section',

'user_id' => 'Originator',  // ✅ NEW

 'status' => 'Status'

];



// ✅ GET CURRENT SORT PARAMETERS

$currentSortBy = isset($_GET['sortby']) ? trim($_GET['sortby']) : 'no_drf';

$currentSortOrder = isset($_GET['sortorder']) ? strtoupper(trim($_GET['sortorder'])) : 'DESC';



// ✅ VALIDASI: Pastikan sort column valid

if (!array_key_exists($currentSortBy, $sortableColumns)) {

$currentSortBy = 'no_drf';

}



// ✅ VALIDASI: Pastikan sort order valid

if (!in_array($currentSortOrder, ['ASC', 'DESC'])) {

$currentSortOrder = 'DESC';

}



/**

* ✅ FUNCTION: Generate sort link dengan toggle ASC/DESC

*/

function generateSortLink($column, $currentSortBy, $currentSortOrder) {

// Determine next order (toggle)

if ($currentSortBy === $column) {

$nextOrder = ($currentSortOrder === 'ASC') ? 'DESC' : 'ASC';

} else {

$nextOrder = 'DESC'; // Default untuk kolom baru

}


// Build URL dengan semua parameter yang ada

$params = $_GET;

$params['sortby'] = $column;

$params['sortorder'] = $nextOrder;


return '?' . http_build_query($params);

}



/**

* ✅ FUNCTION: Get sort icon untuk display

*/

function getSortIcon($column, $currentSortBy, $currentSortOrder) {

if ($currentSortBy !== $column) {

return '<span class="glyphicon glyphicon-sort text-muted" style="font-size:11px;"></span>';

}


if ($currentSortOrder === 'ASC') {

return '<span class="glyphicon glyphicon-sort-by-attributes text-primary" style="font-size:11px;"></span>';

} else {

return '<span class="glyphicon glyphicon-sort-by-attributes-alt text-primary" style="font-size:11px;"></span>';

}

}

// ===== SPECIAL HANDLING: Manual =====
$isManualType = (strcasecmp($type, 'Manual') === 0);

// ===== AUTO-FILTER: Remove filters yang kolom database-nya tidak ada =====
if (!$isManualType) {
    foreach ($filterConfig as $filterKey => $isEnabled) {
        if (!$isEnabled) continue;
        
        // SKIP filters yang tidak butuh kolom database
        if (in_array($filterKey, ['section_prod', 'device', 'process', 'type'])) continue;
        
        $dbColumn = getDbColumn($filterKey);
        
        // Jika kolom tidak ada di database, auto-disable filter ini
        if (!in_array($dbColumn, $availableDbColumns)) {
            $filterConfig[$filterKey] = false;
        }
    }
}

// Function untuk get filter label dan options
function getFilterData($filterKey, $globalFilters, $docTypeName = '') {
    if (isset($globalFilters[$filterKey])) {
        $filterData = [
            'label' => $globalFilters[$filterKey]['label'],
            'options' => $globalFilters[$filterKey]['options']
        ];
        
        // ✅ Special handling untuk type filter (dynamic)
        if ($filterKey === 'type' && !empty($docTypeName)) {
            if (isset($globalFilters['type']['options_by_doctype'][$docTypeName])) {
                $filterData['options'] = $globalFilters['type']['options_by_doctype'][$docTypeName];
            }
        }
        
        return $filterData;
    }
    
    // Fallback default
    return [
        'label' => ucfirst(str_replace('_', ' ', $filterKey)),
        'options' => []
    ];
}

// Mapping parameter GET untuk backward compatibility
function getParamName($filterKey) {
    $mapping = [
        'section_dept' => 'section',
        'section_prod' => 'section',
        'process' => 'proc',
        'category' => 'cat',
        'device' => 'device',
        'status' => 'status',
        'type' => 'doctype',
        'language' => 'lang'
    ];
    
    return isset($mapping[$filterKey]) ? $mapping[$filterKey] : $filterKey;
}

// Mapping database column untuk section types
function getDbColumn($filterKey) {
    if ($filterKey === 'section_dept') return 'section';
    if ($filterKey === 'section_prod') return 'section_prod';
    if ($filterKey === 'process') return 'process';
    if ($filterKey === 'category') return 'category';
    if ($filterKey === 'type') return 'doc_type';
    if ($filterKey === 'device') return 'device';
    if ($filterKey === 'status') return 'status';
    if ($filterKey === 'language') return 'language';
    return $filterKey;
}

// Check if this page needs CASCADE dropdown (section_prod + device)
$useCascadeDropdown = !$isManualType && 
                      isset($filterConfig['section_prod']) && $filterConfig['section_prod'] === true 
                      && isset($filterConfig['device']) && $filterConfig['device'] === true;

// Title halaman
$pageTitle = htmlspecialchars($type);
if (!empty($subtype)) {
    $pageTitle .= " - " . htmlspecialchars($subtype);
}
?>

<!-- jQuery -->
<script type="text/javascript" src="bootstrap/js/jquery.min.js"></script>
<link href="bootstrap/css/bootstrap.min.css" rel="stylesheet">

<style>
    /* ============================================

✅ SORTING STYLES

============================================ */

<style>

/* Username Column Styling */

.user-column {

    min-width: 150px;

    max-width: 180px;

}

.action-row {
    display: block;
    margin-bottom: 3px; /* Jarak antar baris */
    white-space: nowrap;
}
.action-row .btn {
    margin-right: 2px; /* Jarak antar tombol */
    padding: 2px 5px;
}

.user-info-inline {

    display: flex;

    flex-direction: column;

    gap: 3px;

}



.user-info-inline .user-name {

    font-weight: 600;

    color: #333;

    font-size: 13px;

}



.user-info-inline .user-id {

    color: #6c757d;

    font-size: 11px;

    font-family: 'Courier New', monospace;

}



/* Sortable Header Enhancement */

thead th a {

    color: #000;

    text-decoration: none;

    display: block;

    padding: 4px;

    transition: background-color 0.2s;

}



thead th a:hover {

    background-color: rgba(0, 0, 0, 0.05);

    color: #000;

}



/* Icon spacing */

thead th .glyphicon {

    margin-left: 4px;

    font-size: 10px;

}



thead th a {

display: block;

padding: 8px 5px;

transition: background-color 0.2s, color 0.2s;

}



thead th a:hover {

background-color: rgba(0, 0, 0, 0.08);

text-decoration: none !important;

color: #000 !important;

}



thead th .glyphicon {

font-size: 11px;

margin-left: 5px;

vertical-align: middle;

}



/* Active sort column highlight */

thead th a .text-primary {

color: #0066cc !important;

}



/* Sort info banner */

.sort-info {

background: #e7f3ff;

border-left: 4px solid #2196F3;

padding: 10px 15px;

margin: 15px 0;

font-size: 13px;

border-radius: 3px;

}



.sort-info .glyphicon {

margin-right: 5px;

}
.btn-upload-sos { margin-left:6px; }
.modal .form-control { margin-bottom:10px; }
</style>

<?php if ($useCascadeDropdown): ?>
<!-- CASCADE DROPDOWN SCRIPT -->
<script type="text/javascript">
$(document).ready(function() {
    $('#wait_1').hide();
    $('#wait_2').hide();
    
    // Section Production → Device (CASCADE)
    $('#section').change(function(){
        var section_value = $(this).val();
        
        if(section_value == '') {
            $('#result_1').html('<select name="device" id="device" class="form-control"><option value="">--- Select Device ---</option></select>').show();
            $('#result_2').html('<select name="proc" id="proc" class="form-control"><option value="">--- Select Process ---</option></select>').show();
            return;
        }
        
        $('#wait_1').show();
        $('#result_1').hide();
        $('#result_2').hide();
        
        $.ajax({
            url: 'func.php',
            type: 'GET',
            data: { 
                func: 'section', 
                drop_var: section_value 
            },
            success: function(response){
                $('#wait_1').hide();
                $('#result_1').html(response).fadeIn();
                $('#result_2').html('<select name="proc" id="proc" class="form-control"><option value="">--- Select Process ---</option></select>').show();
                attachDeviceEvent();
            },
            error: function(xhr, status, error){
                console.error('AJAX Error:', error);
                $('#wait_1').hide();
                $('#result_1').html('<div class="alert alert-danger">Error loading devices</div>').show();
            }
        });
    });
    
    function attachDeviceEvent() {
        $('#device').off('change').on('change', function(){
            var device_value = $(this).val();
            
            if(device_value == '' || device_value == 'General production' || device_value == 'General PC') {
                $('#result_2').html('<select name="proc" id="proc" class="form-control"><option value="">--- Select Process ---</option><option value="General Process">General Process</option></select>').show();
                return;
            }
            
            $('#wait_2').show();
            $('#result_2').hide();
            
            $.ajax({
                url: 'func.php',
                type: 'GET',
                data: { 
                    func: 'device', 
                    drop_var2: device_value 
                },
                success: function(response){
                    $('#wait_2').hide();
                    $('#result_2').html(response).fadeIn();
                },
                error: function(xhr, status, error){
                    console.error('AJAX Error:', error);
                    $('#wait_2').hide();
                    $('#result_2').html('<div class="alert alert-danger">Error loading processes</div>').show();
                }
            });
        });
    }
    
    // Modal handlers (hanya untuk logged in users)
    <?php if ($isLoggedIn): ?>
    <?php if ($isAdmin): ?>
    // Modal Secure Document (hanya Admin)
    $(document).on('click', '.sec-file', function(e) {
        e.preventDefault();
        var drf = $(this).data('id') || '';
        var lama = $(this).data('lama') || '';
        var status = $(this).data('status') || '';
        
        $('#myModal2 #drf').val(drf);
        $('#myModal2 #lama').val(lama);
        $('#myModal2 #status').val(status);
        $('#myModal2').modal('show');
    });
    <?php endif; ?>

    <?php if ($isAdmin || $isOriginator): ?>
    // Modal Upload Sosialisasi (Admin dan Originator)
    $(document).on('click', '.btn-upload-sos', function(e){
        e.preventDefault();
        var drf = $(this).data('drf');
        var nodoc = $(this).data('nodoc');
        $('#modal_upload_drf').val(drf);
        $('#modal_upload_nodoc').text(nodoc);
        $('#modalSosialisasi').modal('show');
    });
    
    $('#modalSosialisasi').on('hidden.bs.modal', function () {
        $(this).find('form')[0].reset();
    });
    <?php endif; ?>
    
    <?php if ($isAdmin): ?>
    $('#myModal2').on('hidden.bs.modal', function () {
        $(this).find('form')[0].reset();
    });
    <?php endif; ?>
    <?php endif; ?>
    
    // ✅ SORT SELECT HANDLER
    $('#sortSelect').on('change', function(){
        $('#sortInput').val($(this).val());
        $('#filterForm input[type="submit"]').click();
    });
});
</script>
<?php else: ?>
<!-- STANDARD SCRIPT (no cascade) -->
<script type="text/javascript">
$(document).ready(function () {
    <?php if ($isLoggedIn): ?>
    <?php if ($isAdmin): ?>
    // Modal Secure Document (hanya Admin)
    $(document).on('click', '.sec-file', function(e) {
        e.preventDefault();
        var drf = $(this).data('id') || '';
        var lama = $(this).data('lama') || '';
        var status = $(this).data('status') || '';
        
        $('#myModal2 #drf').val(drf);
        $('#myModal2 #lama').val(lama);
        $('#myModal2 #status').val(status);
        $('#myModal2').modal('show');
    });
    <?php endif; ?>

    <?php if ($isAdmin || $isOriginator): ?>
    // Modal Upload Sosialisasi (Admin dan Originator)
    $(document).on('click', '.btn-upload-sos', function(e){
        e.preventDefault();
        var drf = $(this).data('drf');
        var nodoc = $(this).data('nodoc');
        $('#modal_upload_drf').val(drf);
        $('#modal_upload_nodoc').text(nodoc);
        $('#modalSosialisasi').modal('show');
    });
    
    $('#modalSosialisasi').on('hidden.bs.modal', function () {
        $(this).find('form')[0].reset();
    });
    <?php endif; ?>
    
    <?php if ($isAdmin): ?>
    $('#myModal2').on('hidden.bs.modal', function () {
        $(this).find('form')[0].reset();
    });
    <?php endif; ?>
    <?php endif; ?>
    
    // ✅ SORT SELECT HANDLER
    $('#sortSelect').on('change', function(){
        $('#sortInput').val($(this).val());
        $('#filterForm').submit();
    });
});
</script>
<?php endif; ?>

<br />

<h3><?php echo $isManualType ? 'Company Manual List' : htmlspecialchars($type); ?>
<?php if (!empty($subtype)): ?>
    - <?php echo htmlspecialchars($subtype); ?>
<?php endif; ?>
</h3>

<div class="row">
    <div class="col-xs-4 well well-lg">
        <h2>Filter Document - <?php echo htmlspecialchars($type); ?></h2>
        
        <form action="" method="GET" id="filterForm">
            <input type="hidden" name="type" value="<?php echo htmlspecialchars($type); ?>">
            <?php if (!empty($subtype)): ?>
            <input type="hidden" name="subtype" value="<?php echo htmlspecialchars($subtype); ?>">
            <?php endif; ?>
            <input type="hidden" name="sort" id="sortInput" value="<?php echo isset($_GET['sort']) ? htmlspecialchars($_GET['sort']) : 'newest'; ?>">
            
            <table>
                <?php
                // ===== SPECIAL HANDLING: Manual Type =====
                if ($isManualType):
                ?>
                <tr>
                    <td>Language</td>
                    <td>:</td>
                    <td>
                        <select name="lang" class="form-control">
                            <option value="">--- Select Language ---</option>
                            <option value="Indonesian" <?php if(isset($_GET['lang']) && $_GET['lang']=='Indonesian') echo 'selected'; ?>>Indonesian</option>
                            <option value="English" <?php if(isset($_GET['lang']) && $_GET['lang']=='English') echo 'selected'; ?>>English</option>
                        </select>
                    </td>
                </tr>
                
                <?php else: // NORMAL FILTERS FOR OTHER TYPES ?>
                
                <?php
                // ===== FIXED ORDER: Pastikan cascade dropdown selalu berurutan =====
                $orderedFilters = [];
                
                // Jika pakai cascade, prioritaskan section_prod, device, process di awal
                if ($useCascadeDropdown) {
                    $orderedFilters = ['section_prod', 'device', 'process'];
                    
                    // Tambahkan filter lainnya yang aktif
                    foreach ($filterConfig as $filterKey => $isEnabled) {
                        if ($isEnabled && !in_array($filterKey, $orderedFilters)) {
                            $orderedFilters[] = $filterKey;
                        }
                    }
                } else {
                    // Jika tidak pakai cascade, gunakan urutan default dari config
                    foreach ($filterConfig as $filterKey => $isEnabled) {
                        if ($isEnabled) {
                            $orderedFilters[] = $filterKey;
                        }
                    }
                }
                
                // Render filters sesuai urutan yang sudah diatur
                foreach ($orderedFilters as $filterKey):
                    if (!isset($filterConfig[$filterKey]) || !$filterConfig[$filterKey]) continue;
                    
                    $filterData = getFilterData($filterKey, $globalFilters, $type);
                    $filterLabel = $filterData['label'];
                    $filterOptions = $filterData['options'];
                    $paramName = getParamName($filterKey);
                    
                    // ===== SPECIAL HANDLING: CASCADE DROPDOWN =====
                    if ($useCascadeDropdown && $filterKey === 'section_prod'):
                ?>
                
                <tr>
                    <td><?php echo htmlspecialchars($filterLabel); ?></td>
                    <td>:</td>
                    <td>
                        <?php include('func.php'); ?>
                        <select name="<?php echo htmlspecialchars($paramName); ?>" id="section" class="form-control">
                            <option value="">Select <?php echo htmlspecialchars($filterLabel); ?></option>
                            <?php getTierOne(); ?>
                        </select>
                    </td>
                </tr>
                
                <?php elseif ($useCascadeDropdown && $filterKey === 'device'): ?>
                
                <tr>
                    <td>Device</td>
                    <td>:</td>
                    <td>
                        <span id="wait_1" style="display: none;"><img alt="Please Wait" src="images/wait.gif"/></span>
                        <span id="result_1" style="display: none;"></span>
                    </td>
                </tr>
                
                <?php elseif ($useCascadeDropdown && $filterKey === 'process'): ?>
                
                <tr>
                    <td>Process</td>
                    <td>:</td>
                    <td>
                        <span id="wait_2" style="display: none;"><img alt="Please Wait" src="images/wait.gif"/></span>
                        <span id="result_2" style="display: none;"></span>
                    </td>
                </tr>
                
                <?php else: // STANDARD DROPDOWN ?>
                
                <tr>
                    <td><?php echo htmlspecialchars($filterLabel); ?></td>
                    <td>:</td>
                    <td>
                        <select name="<?php echo htmlspecialchars($paramName); ?>" class="form-control">
                            <option value=""> --- Select <?php echo htmlspecialchars($filterLabel); ?> --- </option>
                            <?php 
                                // ✅ FIXED: Hardcode 3 pilihan status untuk konsistensi
                                if ($filterKey === 'status') {
                                    $statusOptions = [
                                        'Approve' => 'Approve',
                                        'Review' => 'Review',
                                        'Pending' => 'Pending'
                                    ];
                                    
                                    foreach ($statusOptions as $value => $label) {
                                        $selected = (isset($_GET[$paramName]) && $_GET[$paramName] === $value) ? 'selected' : '';
                                        echo '<option value="' . htmlspecialchars($value) . '" ' . $selected . '>' . htmlspecialchars($label) . '</option>';
                                    }
                                } else {
                                    // Filter lainnya (normal)
                                    foreach ($filterOptions as $opt) {
                                        $selected = (isset($_GET[$paramName]) && $_GET[$paramName] == $opt) ? 'selected' : '';
                                        echo '<option value="' . htmlspecialchars($opt) . '" ' . $selected . '>' . htmlspecialchars($opt) . '</option>';
                                    }
                                }
                                ?>
                        </select>
                    </td>
                </tr>
                
                <?php 
                    endif; // end special handling
                endforeach; // end foreach filter
                ?>
                
                <?php endif; // end if Manual ?>

                <tr>
                    <td></td>
                    <td></td>
                    <td>
                        <input type="hidden" name="by" value="<?php echo $isManualType ? 'no_doc' : 'no_drf'; ?>">
                        <input type="submit" value="Show" name="submit" class="btn btn-info">
                    </td>
                </tr>
            </table>
        </form>
    </div>
</div>

<?php
// Build query jika form disubmit
if (isset($_GET['submit'])) {
    // ambil session state (untuk logged in users)
    $state = $isLoggedIn && isset($_SESSION['state']) ? $_SESSION['state'] : '';
    $nrp = $isLoggedIn && isset($_SESSION['nrp']) ? $_SESSION['nrp'] : '';
    
    // ===== SPECIAL QUERY FOR MANUAL =====
    if ($isManualType) {
        $lang = isset($_GET['lang']) ? mysqli_real_escape_string($link, $_GET['lang']) : '';
        
        if (empty($lang)) {
    echo "<div class='alert alert-warning' style='margin-top:20px;'>Please select a language first.</div>";
} else {
    // ✅ PERBAIKAN: Tambahkan LEFT JOIN users
    $sql = "SELECT docu.*, users.name as user_name 
            FROM docu 
            LEFT JOIN users ON docu.user_id = users.username
            WHERE docu.section='Manual' AND docu.title='$lang' 
            ORDER BY no_doc";
    $result = mysqli_query($link, $sql);
            
            if (!$result) {
                echo "<div class='alert alert-danger'>Query error: ". htmlspecialchars(mysqli_error($link)) ."</div>";
                exit;
            }
            
            $rowCount = mysqli_num_rows($result);
            
            // Display results for Manual
            ?>
            <br /><br />
            <h3>Manual List: <strong>Language: <?php echo htmlspecialchars($lang); ?></strong></h3>
            
            <?php if ($rowCount == 0): ?>
                <div class='alert alert-warning' style='margin:20px;'>
                    <h4><span class='glyphicon glyphicon-search'></span> No documents found</h4>
                    <p>No Manual documents found for language: <strong><?php echo htmlspecialchars($lang); ?></strong></p>
                </div>
            <?php else: ?>
            
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead style="background:#00FFFF;">
                        <tr>
                            <th>No</th>
                            <th>Title</th>
                            <th>Language</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php
                    $i = 1;
                    while ($info = mysqli_fetch_assoc($result)) {
                        // ✅ GUNAKAN SMART FILE LOCATOR
                        $fileUrl = findDocumentPath($info['file'], $info['doc_type'], $info['no_drf']);
                        
                        // 🔍 DEBUG: Tampilkan info file jika debug mode aktif
                        if ($debugMode) {
                            $fullServerPath = $_SERVER['DOCUMENT_ROOT'] . $fileUrl;
                            $fileExists = file_exists($fullServerPath) ? '✅ EXISTS' : '❌ NOT FOUND';
                            echo "<div class='alert alert-warning' style='font-size:11px; margin:5px;'>";
                            echo "<strong>File:</strong> {$info['file']}<br>";
                            echo "<strong>Doc Type:</strong> {$info['doc_type']}<br>";
                            echo "<strong>Generated URL:</strong> {$fileUrl}<br>";
                            echo "<strong>Server Path:</strong> {$fullServerPath}<br>";
                            echo "<strong>Status:</strong> {$fileExists}";
                            echo "</div>";
                        }
                    ?>
                        <tr>
                            <td><?php echo $i; ?></td>
                            <td>
                                <a href="<?php echo htmlspecialchars($fileUrl); ?>" target="_blank">
                                    <?php echo htmlspecialchars($info['no_doc']);?>
                                </a>
                            </td>
                            <td><?php echo htmlspecialchars($info['title']);?></td>
                        </tr>
                    <?php
                        $i++;
                    }
                    ?>
                    </tbody>
                </table>
            </div>
            
            <?php
            endif; // end if rowCount > 0
            mysqli_free_result($result);
        }
        
    } else {
        // ===== NORMAL QUERY FOR OTHER DOCUMENT TYPES =====
        
        // WHERE condition untuk doc_type (WAJIB)
        $whereConditions = ["docu.doc_type = '" . mysqli_real_escape_string($link, $type) . "'"];
        
        // ===== FLEXIBLE FILTER WITH JOIN SUPPORT =====
        $needJoinDevice = false;
        $section_prod_value = '';
        
        foreach ($filterConfig as $filterKey => $isEnabled) {
            if (!$isEnabled) continue;
            
            // Get parameter name
            $paramName = getParamName($filterKey);
            
            // ✅ SKIP section_prod dari WHERE karena pakai JOIN
            if ($filterKey === 'section_prod') {
                // HANYA tambahkan filter jika user memilih nilai
                if (isset($_GET[$paramName]) && trim($_GET[$paramName]) !== '') {
                    $section_prod_value = mysqli_real_escape_string($link, $_GET[$paramName]);
                    $needJoinDevice = true;
                }
                continue;
            }
            
            // Get database column name
            $dbColumn = getDbColumn($filterKey);
            
            // HANYA tambahkan filter jika user memilih nilai
            if (isset($_GET[$paramName]) && trim($_GET[$paramName]) !== '') {
                // ✅ FIXED: Special handling untuk status filter
                if ($filterKey === 'status') {
                    $status_value = trim($_GET[$paramName]);
                    
                    if ($status_value === 'Approve') {
                        // User pilih "Approve" → cari dokumen dengan status "Secured" ATAU "Approved"
                        $whereConditions[] = "(TRIM(LOWER(docu.status)) = 'secured' OR TRIM(LOWER(docu.status)) = 'approved')";
                    } else {
                        // Review dan Pending langsung match
                        $whereConditions[] = "(TRIM(LOWER(docu.status)) = LOWER('" . mysqli_real_escape_string($link, $status_value) . "'))";
                    }
                } else {
                    // Filter lainnya (normal)
                    $whereConditions[] = "docu.$dbColumn = '" . mysqli_real_escape_string($link, $_GET[$paramName]) . "'";
                }
            }
        }
        
        // ===== BUILD SQL QUERY =====
        // ===== ✅ BUILD SQL QUERY WITH NEW SORTING =====

// Gunakan parameter sorting yang baru (sortby & sortorder)

$orderByColumn = mysqli_real_escape_string($link, $currentSortBy);

$orderByDirection = $currentSortOrder; // Sudah divalidasi di atas (ASC/DESC)
        
        // Base query
        // Base query

if ($needJoinDevice) {

    // Query dengan JOIN ke device table DAN users table

    $sql = "SELECT docu.*, users.name as user_name 

            FROM docu

            LEFT JOIN device ON docu.device = device.name

            LEFT JOIN users ON docu.user_id = users.username

            WHERE " . implode(' AND ', $whereConditions);

    

    if (!empty($section_prod_value)) {

        $sql .= " AND device.group_dev = '$section_prod_value'";

    }

    

    $sql .= " ORDER BY docu.$orderByColumn $orderByDirection";

} else {

    // Query normal dengan JOIN users

    $sql = "SELECT docu.*, users.name as user_name 

            FROM docu

            LEFT JOIN users ON docu.user_id = users.username

            WHERE " . implode(' AND ', $whereConditions) . " 

            ORDER BY docu.$orderByColumn $orderByDirection";

}
        
        $result = mysqli_query($link, $sql);
        
        if (!$result) {
            echo "<div class='alert alert-danger'>Query error: ". htmlspecialchars(mysqli_error($link)) ."</div>";
            echo "<div class='alert alert-info'>Query: " . htmlspecialchars($sql) . "</div>";
            exit;
        }
        
        $rowCount = mysqli_num_rows($result);
?>

<br /><br />
<h3>Document List: <strong><?php echo $pageTitle; ?></strong></h3>

<!--  SORTING CONTROL -->


<?php if ($rowCount == 0): ?>
    <div class='alert alert-warning' style='margin:20px;'>
        <h4><span class='glyphicon glyphicon-search'></span> Tidak ada dokumen yang ditemukan</h4>
        <p>Tidak ada dokumen <strong><?php echo htmlspecialchars($type); ?></strong> dengan filter yang Anda pilih.</p>
        <hr>
        <p class='text-left'><strong>Filter yang aktif:</strong></p>
        <ul class='text-left'>
        <?php
        // Tampilkan filter yang digunakan
        foreach ($filterConfig as $filterKey => $isEnabled) {
            if (!$isEnabled) continue;
            $paramName = getParamName($filterKey);
            if (isset($_GET[$paramName]) && trim($_GET[$paramName]) !== '') {
                $filterData = getFilterData($filterKey, $globalFilters, $type);
                echo "<li><strong>" . htmlspecialchars($filterData['label']) . ":</strong> " . htmlspecialchars($_GET[$paramName]) . "</li>";
            }
        }
        ?>
        </ul>
        <p class='text-muted'><small>Coba gunakan filter yang berbeda atau klik <strong>Show</strong> tanpa filter untuk melihat semua dokumen.</small></p>
    </div>
<?php else: ?>

<div class="table-responsive">

    <table class="table table-hover">

        <thead style="background:#00FFFF;">

            <tr>

                <th style="width:40px;">No</th>

                

                <!-- ✅ SORTABLE: Date -->

                <th style="cursor:pointer; min-width:100px;">

                    <a href="<?php echo generateSortLink('tgl_upload', $currentSortBy, $currentSortOrder); ?>">

                        Date <?php echo getSortIcon('tgl_upload', $currentSortBy, $currentSortOrder); ?>

                    </a>

                </th>

                

                <!-- ✅ SORTABLE: No. Document -->

                <th style="cursor:pointer; min-width:120px;">

                    <a href="<?php echo generateSortLink('no_doc', $currentSortBy, $currentSortOrder); ?>">

                        No. Document <?php echo getSortIcon('no_doc', $currentSortBy, $currentSortOrder); ?>

                    </a>

                </th>

                

                <!-- ✅ SORTABLE: No Rev -->

                <th style="cursor:pointer; min-width:70px; text-align:center;">

                    <a href="<?php echo generateSortLink('no_rev', $currentSortBy, $currentSortOrder); ?>">

                        No Rev. <?php echo getSortIcon('no_rev', $currentSortBy, $currentSortOrder); ?>

                    </a>

                </th>

                

                <!-- ✅ SORTABLE: DRF -->

                <th style="cursor:pointer; min-width:100px;">

                    <a href="<?php echo generateSortLink('no_drf', $currentSortBy, $currentSortOrder); ?>">

                        DRF <?php echo getSortIcon('no_drf', $currentSortBy, $currentSortOrder); ?>

                    </a>

                </th>

                

                <!-- ✅ NEW COLUMN: Originator/User -->

                <th class="user-column" style="cursor:pointer;">

                    <a href="<?php echo generateSortLink('user_id', $currentSortBy, $currentSortOrder); ?>">

                        Uploader Name <?php echo getSortIcon('user_id', $currentSortBy, $currentSortOrder); ?>

                    </a>

                </th>

                

                <!-- ✅ SORTABLE: Title -->

                <th style="cursor:pointer; min-width:350px;">

                    <a href="<?php echo generateSortLink('title', $currentSortBy, $currentSortOrder); ?>">

                        Title <?php echo getSortIcon('title', $currentSortBy, $currentSortOrder); ?>

                    </a>

                </th>

                

                <!-- ✅ SORTABLE: Process -->

                <th style="cursor:pointer; min-width:100px;">

                    <a href="<?php echo generateSortLink('process', $currentSortBy, $currentSortOrder); ?>">

                        Process <?php echo getSortIcon('process', $currentSortBy, $currentSortOrder); ?>

                    </a>

                </th>

                

                <!-- ✅ SORTABLE: Section -->

                <th style="cursor:pointer; min-width:100px;">

                    <a href="<?php echo generateSortLink('section', $currentSortBy, $currentSortOrder); ?>">

                        Section <?php echo getSortIcon('section', $currentSortBy, $currentSortOrder); ?>

                    </a>

                </th>


                <th style="cursor:pointer; min-width:100px;">
                    <a href="<?php echo generateSortLink('status', $currentSortBy, $currentSortOrder); ?>">
                        Status <?php echo getSortIcon('status', $currentSortBy, $currentSortOrder); ?>
                    </a>
                </th>
                

                <th style="min-width:180px;">Action</th>

                <th style="min-width:100px; text-align:center;">Evidence</th>

            </tr>

        </thead>

        <tbody>

        <?php

        $i = 1;

        while ($info = mysqli_fetch_assoc($result)) {

            $has_sos = !empty($info['sos_file']);

            

            // ✅ GUNAKAN SMART FILE LOCATOR

            $fileUrl = findDocumentPath($info['file'], $info['doc_type'], $info['no_drf']);

            

            // ✅ EXTRACT user name dan user_id

            $userName = !empty($info['user_name']) ? htmlspecialchars($info['user_name']) : htmlspecialchars($info['user_id']);

            $userId = htmlspecialchars($info['user_id']);

        ?>

            <tr>

                <td><?php echo $i; ?></td>

                <td><?php echo htmlspecialchars($info['tgl_upload']);?></td>

                <td><?php echo htmlspecialchars($info['no_doc']);?></td>

                <td style="text-align:center;"><?php echo htmlspecialchars($info['no_rev']);?></td>

                <td><?php echo htmlspecialchars($info['no_drf']);?></td>

                

                <!-- ✅ NEW COLUMN: Display User Name + User ID -->

                <td class="user-column">

                    <div class="user-info-inline">

                        <span class="user-name" title="<?php echo $userId; ?>">

                            <?php echo $userName; ?>

                        </span>

                        <span class="user-id"><?php echo $userId; ?></span>

                    </div>

                </td>

                

                <td>

                    <a href="<?php echo htmlspecialchars($fileUrl); ?>" target="_blank">

                        <?php echo htmlspecialchars($info['title']);?>

                    </a>

                </td>

                <td><?php echo htmlspecialchars($info['process']);?></td>

                <td><?php echo htmlspecialchars($info['section']);?></td>

                <td>
    <?php
    $status = trim($info['status']);
    $badgeClass = 'default';
    $displayStatus = ucfirst(strtolower($status));
    
    // Color coding based on status
    if (strcasecmp($status, 'Secured') === 0 || strcasecmp($status, 'Approved') === 0) {
        $badgeClass = 'success';
        $displayStatus = 'Approve';
    } elseif (strcasecmp($status, 'Review') === 0) {
        $badgeClass = 'warning';
    } elseif (strcasecmp($status, 'Pending') === 0) {
        $badgeClass = 'info';
    }
    ?>
    <span class="label label-<?php echo $badgeClass; ?>">
        <?php echo htmlspecialchars($displayStatus); ?>
    </span>
</td>



                <!-- KOLOM ACTION (tetap sama) -->

                <td style="white-space:nowrap;">

                    <!-- VIEW buttons -->

                    <a href="detail.php?drf=<?php echo urlencode($info['no_drf']);?>&no_doc=<?php echo urlencode($info['no_doc']);?><?php echo $isLoggedIn ? '' : '&public=1'; ?>" 

                       class="btn btn-xs btn-info" title="lihat detail">

                        <span class="glyphicon glyphicon-search"></span>

                    </a>



                    <a href="lihat_approver.php?drf=<?php echo urlencode($info['no_drf']);?>" 

                       class="btn btn-xs btn-info" title="lihat approver">

                        <span class="glyphicon glyphicon-user"></span>

                    </a>



                    <a href="radf.php?drf=<?php echo urlencode($info['no_drf']);?>&section=<?php echo urlencode($info['section']);?>" 

                       class="btn btn-xs btn-info" title="lihat RADF">

                        <span class="glyphicon glyphicon-eye-open"></span>

                    </a>



                    <?php if ($isAdmin): ?>

                        <!-- ADMIN buttons -->

                        <a href="edit_doc.php?drf=<?php echo urlencode($info['no_drf']);?>" 

                           class="btn btn-xs btn-primary" title="Edit Doc">

                            <span class="glyphicon glyphicon-pencil"></span>

                        </a>

                        

                        <a href="del_doc.php?drf=<?php echo urlencode($info['no_drf']);?>" 

                           class="btn btn-xs btn-danger" 

                           onClick="return confirm('Delete document <?php echo addslashes($info['no_doc']); ?>?')" 

                           title="Delete Doc">

                            <span class="glyphicon glyphicon-remove"></span>

                        </a>



                        <?php 

                        $currentStatus = trim(strtolower($info['status']));

                        if ($currentStatus === 'secured' || $currentStatus === 'approved'):

                            $btnClass = ($currentStatus === 'approved') ? 'btn-warning' : 'btn-success';

                            $btnTitle = ($currentStatus === 'approved') ? 'Approve to Secure' : 'Secure Document';

                        ?>

                            <a data-toggle="modal" data-target="#myModal2"

                                data-id="<?php echo htmlspecialchars($info['no_drf']); ?>"

                                data-nodoc="<?php echo htmlspecialchars($info['no_doc']); ?>"

                                data-lama="<?php echo htmlspecialchars($info['file']); ?>"

                                data-status="<?php echo htmlspecialchars($info['status']); ?>"

                                class="btn btn-xs <?php echo $btnClass; ?> sec-file" 

                                title="<?php echo $btnTitle; ?>">

                                <span class="glyphicon glyphicon-lock"></span>

                            </a>

                        <?php endif; ?>

                        

                        <a href="ganti_doc.php?drf=<?php echo urlencode($info['no_drf']);?>&type=<?php echo urlencode($info['doc_type']);?>" 

                           class="btn btn-xs btn-warning" title="Ganti Doc">

                            <span class="glyphicon glyphicon-refresh"></span> Ganti

                        </a>

                    <?php endif; ?>

                </td>



                <!-- KOLOM EVIDENCE (tetap sama) -->

                <td style="text-align:center;">

                    <?php

                    $currentPageUrl = $_SERVER['PHP_SELF'];

                    if (!empty($_SERVER['QUERY_STRING'])) {

                        $currentPageUrl .= '?' . $_SERVER['QUERY_STRING'];

                    }

                    $encodedReturnUrl = urlencode($currentPageUrl);

                    ?>

                    

                    <?php if ($has_sos): ?>

                        <a href="lihat_evidence.php?drf=<?php echo urlencode($info['no_drf']); ?>&return_url=<?php echo $encodedReturnUrl; ?>" 

                           class="btn btn-xs btn-primary" title="Lihat Detail Evidence">

                            <span class="glyphicon glyphicon-file"></span>

                        </a>

                    <?php else: ?>

                        <?php if ($isLoggedIn && ($isAdmin || $isOriginator)): ?>

                            <button type="button"

                                class="btn btn-xs btn-success btn-upload-sos"

                                data-drf="<?php echo htmlspecialchars($info['no_drf']); ?>"

                                data-nodoc="<?php echo htmlspecialchars($info['no_doc']); ?>"

                                data-return-url="<?php echo htmlspecialchars($encodedReturnUrl); ?>"

                                title="Upload Evidence">

                                <span class="glyphicon glyphicon-upload"></span> Upload

                            </button>

                        <?php else: ?>

                            <span class="text-muted" style="font-size:11px; font-style:italic;">Belum ada</span>

                        <?php endif; ?>

                    <?php endif; ?>

                </td>

            </tr>

        <?php

            $i++;

        }

        ?>

        </tbody>

    </table>

</div>

<?php
    endif; // end if rowCount > 0
    mysqli_free_result($result);
    
    } // end else (normal doc types)
    
} else {
    // Tampilkan instruksi jika belum submit
    echo "<div class='alert alert-info' style='margin-top:20px;'>";
    echo "<h4><span class='glyphicon glyphicon-info-sign'></span> Cara Menggunakan</h4>";
    
    if ($isManualType) {
        echo "<p>Select a <strong>Language</strong> and click <strong>Show</strong> to display company manuals.</p>";
    } elseif ($useCascadeDropdown) {
        echo "<p>Untuk melihat dokumen <strong>" . htmlspecialchars($type) . "</strong>:</p>";
        echo "<ol>";
        echo "<li>Pilih <strong>Section (Production)</strong> terlebih dahulu</li>";
        echo "<li>Pilih <strong>Device</strong> (akan muncul otomatis setelah pilih section)</li>";
        echo "<li>Pilih <strong>Process</strong> (opsional, akan muncul setelah pilih device)</li>";
        echo "<li>Pilih filter tambahan lainnya jika diperlukan</li>";
        echo "<li>Klik tombol <strong>Show</strong></li>";
        echo "</ol>";
    } else {
        echo "<p>Klik tombol <strong>Show</strong> untuk menampilkan <strong>SEMUA dokumen " . htmlspecialchars($type) . "</strong>.</p>";
        echo "<p>Atau pilih filter terlebih dahulu untuk menyaring hasil:</p>";
        echo "<ul>";
        
        // List filter yang tersedia
        foreach ($filterConfig as $filterKey => $isEnabled) {
            if (!$isEnabled) continue;
            $filterData = getFilterData($filterKey, $globalFilters, $type);
            echo "<li><strong>" . htmlspecialchars($filterData['label']) . "</strong>";
            
            // Tampilkan options untuk filter type
            if ($filterKey === 'type' && !empty($filterData['options'])) {
                echo " (" . implode(', ', $filterData['options']) . ")";
            }
            echo "</li>";
        }
        
        echo "</ul>";
    }
    
    // Info submenu (jika ada)
    if (!empty($subtype)) {
        echo "<hr>";
        echo "<p class='text-muted'><small><span class='glyphicon glyphicon-tag'></span> Anda berada di submenu: <strong>" . htmlspecialchars($subtype) . "</strong></small></p>";
    }
    
    echo "</div>";
}
?>

<?php if ($isAdmin): ?>
<!-- Modal Secure Document (hanya untuk Admin) -->
<div class="modal fade" id="myModal2" tabindex="-1" role="dialog" aria-labelledby="myModal2Label" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-hidden="true">&times;</button>
                <h4 class="modal-title" id="myModal2Label">Secure Document</h4>
            </div>
            <div class="modal-body">
                <form name="secure_doc" method="POST" action="process.php" enctype="multipart/form-data">
                    <input type="hidden" name="drf" id="drf" class="form-control" value=""/>
                    <input type="hidden" name="lama" id="lama" class="form-control" value=""/>
                    <input type="hidden" name="status" id="status" class="form-control" value=""/>
                    <div class="form-group">
                        <label>Upload New Secured File:</label>
                        <input type="file" name="baru" class="form-control" required>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                        <button type="submit" name="upload" value="Update" class="btn btn-primary" onclick="return confirm('Are you sure you want to secure this document?');">Update</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($isAdmin || $isOriginator): /* ✅ Modal HANYA untuk Admin & Originator */ ?>
<!-- Modal Upload Evidence (Admin & Originator) -->
<div class="modal fade" id="modalSosialisasi" tabindex="-1" role="dialog" aria-labelledby="modalSosLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="upload_evidence.php" enctype="multipart/form-data">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-hidden="true">&times;</button>
                    <h4 class="modal-title" id="modalSosLabel">Upload Evidence</h4>
                </div>
                <div class="modal-body">
                    <p>Upload evidence untuk No. Document: <strong id="modal_upload_nodoc"></strong></p>
                    <input type="hidden" name="drf" id="modal_upload_drf" value="">
                    <?php
                    if (empty($_SESSION['csrf_token'])) {
                        if (function_exists('random_bytes')) {
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                        } else {
                            $_SESSION['csrf_token'] = bin2hex(openssl_random_pseudo_bytes(32));
                        }
                    }
                    ?>
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <div class="form-group">
                        <label>File bukti (pdf / jpg / png)</label>
                        <input type="file" name="sos_file" class="form-control" accept=".pdf,.jpg,.jpeg,.png" required>
                    </div>
                    <div class="form-group">
                        <label>Catatan / Keterangan</label>
                        <textarea name="notes" class="form-control" rows="3" placeholder="Tuliskan catatan atau keterangan evidence..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default" data-dismiss="modal">Batal</button>
                    <button type="submit" name="upload_evidence" class="btn btn-success">Upload</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<script src="bootstrap/js/bootstrap.min.js"></script>
<?php
include('header.php');

/**
 * ✅ HELPER: URL-encode path components (preserve slashes)
 */
function rawurlencode_path($path) {
    $parts = explode('/', $path);
    $encoded = array_map('rawurlencode', $parts);
    return implode('/', $encoded);
}

/**
 * ✅ Fungsi untuk mencari path dokumen dengan case-insensitive support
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
    
    // ===== CEK APAKAH SUDAH ADA EXTENSION =====
    $fileInfo = pathinfo($filename);
    $hasExtension = !empty($fileInfo['extension']) && 
                    in_array(strtolower($fileInfo['extension']), ['pdf', 'docx', 'doc', 'xlsx', 'xls', 'png', 'jpg', 'jpeg']);
    
    // ===== DEFINE EXTENSION VARIANTS =====
    if ($hasExtension) {
        $baseFilename = $fileInfo['dirname'] !== '.' 
            ? $fileInfo['dirname'] . '/' . $fileInfo['filename'] 
            : $fileInfo['filename'];
        
        $extensionVariants = ['', '.' . $fileInfo['extension'], '.' . strtoupper($fileInfo['extension'])];
        $filenameVariants = [$filename, $baseFilename];
    } else {
        // ✅ PRIORITASKAN file tanpa extension DULU
        $filenameVariants = [$filename];
        $extensionVariants = ['', '.pdf', '.PDF', '.docx', '.DOCX', '.doc', '.DOC', '.xlsx', '.XLSX'];
    }
    
    // ===== ✅ PRIORITY 1: CEK ROOT FOLDER documents/ DULU (file lama) =====
    foreach ($filenameVariants as $fileVariant) {
        // ✅ SKIP jika filename sudah mengandung subfolder (contoh: "Form/MIS30.pdf")
        // File dengan subfolder akan dicek di PRIORITY 2
        if (strpos($fileVariant, '/') !== false) {
            continue;
        }
        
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
            // ✅ SKIP jika filename sudah mengandung subfolder
            if (strpos($fileVariant, '/') !== false) {
                continue;
            }
            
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
            // ✅ SKIP jika sudah ada subfolder
            if (strpos($fileVariant, '/') !== false) {
                continue;
            }
            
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
?>
<!DOCTYPE html>
<head>
    <script src="js/highcharts.js"></script>
    <script src="js/exporting.js"></script>
</head>
<body> <br /><br /><br /><br />

<div id="profile">
    <div class="alert alert-info" role="alert">
        <b id="welcome">Welcome : <i><?php echo htmlspecialchars($name); ?>, anda login sebagai <?php echo htmlspecialchars($state);?></i></b>
    </div>
</div>

<div class="well well-lg">
    <img src="images/stamped.jpg" class="img-responsive" alt="Responsive image">
    <div class="row">
        <div class="col-xs-offset-2 col-xs-8">
            <div class="alert alert-warning" role="alert" style="margin-top:-110px;">
                <b id="welcome">Bapak / Ibu sekalian harap untuk memastikan kembali dokumen (prosedur, instruksi kerja, Formulir, atau check sheet) yang disimpan atau digunakan di area kerja bapak dan ibu telah memiliki stempel dari pengendali dokumen (document control).</b>
            </div>
        </div>
    </div>
</div>
    
<script type="text/javascript">
$(function () { // Cara penulisan $(document).ready() yang lebih singkat
    var chart1 = new Highcharts.Chart({
        chart: {
            renderTo: 'container',
            type: 'column'
        },
        title: {
            text: 'Grafik Jumlah Dokumen Aktif'
        },
        xAxis: {
            categories: ['Section']
        },
        yAxis: {
            title: {
                text: 'Jumlah Dokumen'
            }
        },
        series: [
        <?php
        include 'koneksi.php';
        $seriesData = []; // Tampung data dalam array
        $sql = "SELECT DISTINCT section FROM docu ORDER BY section"; 
        $query = mysqli_query($link, $sql) or die(mysqli_error($link));

        while ($ret = mysqli_fetch_array($query)) {
            $section = $ret['section'];
            // Perbaiki query untuk menghitung jumlah dan ejaan 'Obsolete'
            $sql_jumlah = "SELECT COUNT(section) AS jumlah FROM docu WHERE section='" . mysqli_real_escape_string($link, $section) . "' AND section <> 'Manual' AND status <> 'Obsolete'";
            $query_jumlah = mysqli_query($link, $sql_jumlah) or die(mysqli_error($link));
            $data = mysqli_fetch_array($query_jumlah);
            $jumlah = $data['jumlah'] ?? 0; // Default ke 0 jika null

            // Tambahkan data ke array
            $seriesData[] = "{ name: '" . addslashes($section) . "', data: [" . $jumlah . "] }";
        }
        // Gabungkan data dengan koma, ini secara otomatis menangani koma terakhir
        echo implode(",", $seriesData); 
        ?>
        ]
    });
});
</script>

<div class="row">
    <div id='container' class="col-xs-12 well well-lg"></div>
</div>

<div class="">
    <div class="row">
        <div class="col-xs-12 well well-lg">
            Latest Uploaded Document:
            <table class="table">
                <tbody>
                    <tr>
                        <?php 
                        // ✅ FIXED: Tambahkan status 'Approved' dan urutkan berdasarkan tgl_upload
                        $query_proc = "SELECT no_doc, file, tgl_upload, status, no_drf, doc_type
                                      FROM docu 
                                      WHERE doc_type = 'Procedure' 
                                      AND STATUS IN ('Review', 'Approved')
                                      ORDER BY tgl_upload DESC, no_drf DESC 
                                      LIMIT 3";
                        $res_proc = mysqli_query($link, $query_proc) or die(mysqli_error($link));
                        ?>
                        <td>Procedure</td><td>:</td>
                        <td>
                            <?php 
                            $count = 0;
                            while ($data = mysqli_fetch_array($res_proc)) { 
                                if ($count > 0) echo ', ';
                                $status_badge = '';
                                if ($data['status'] == 'Approved') {
                                    $status_badge = ' <span class="label label-success">Approved</span>';
                                } else if ($data['status'] == 'Review') {
                                    $status_badge = ' <span class="label label-info">Review</span>';
                                }
                                
                                // ✅ Gunakan findDocumentPath()
                                $docPath = findDocumentPath($data['file'], $data['doc_type'], $data['no_drf']);
                            ?>
                                <a href="<?php echo htmlspecialchars($docPath); ?>" 
                                   title="<?php echo htmlspecialchars($data['tgl_upload']); ?>">
                                    <?php echo htmlspecialchars($data['no_doc']);?>
                                </a><?php echo $status_badge; ?>
                            <?php 
                                $count++;
                            } 
                            if ($count == 0) {
                                echo '<em class="text-muted">No documents available</em>';
                            }
                            ?>
                        </td>
                    </tr>
                    <tr>
                        <?php 
                        // ✅ FIXED: Work Instruction
                        $query_wi = "SELECT no_doc, file, tgl_upload, status, no_drf, doc_type
                                    FROM docu 
                                    WHERE doc_type = 'WI' 
                                    AND STATUS IN ('Review', 'Approved')
                                    ORDER BY tgl_upload DESC, no_drf DESC 
                                    LIMIT 3";
                        $res_wi = mysqli_query($link, $query_wi) or die(mysqli_error($link));
                        ?>
                        <td>Work Instruction</td><td>:</td>
                        <td>
                            <?php 
                            $count = 0;
                            while ($data = mysqli_fetch_array($res_wi)) { 
                                if ($count > 0) echo ', ';
                                $status_badge = '';
                                if ($data['status'] == 'Approved') {
                                    $status_badge = ' <span class="label label-success">Approved</span>';
                                } else if ($data['status'] == 'Review') {
                                    $status_badge = ' <span class="label label-info">Review</span>';
                                }
                                
                                // ✅ Gunakan findDocumentPath()
                                $docPath = findDocumentPath($data['file'], $data['doc_type'], $data['no_drf']);
                            ?>
                                <a href="<?php echo htmlspecialchars($docPath); ?>" 
                                   title="<?php echo htmlspecialchars($data['tgl_upload']); ?>">
                                    <?php echo htmlspecialchars($data['no_doc']);?>
                                </a><?php echo $status_badge; ?>
                            <?php 
                                $count++;
                            } 
                            if ($count == 0) {
                                echo '<em class="text-muted">No documents available</em>';
                            }
                            ?>
                        </td>
                    </tr>
                    <tr>
                        <?php 
                        // ✅ FIXED: Form
                        $query_form = "SELECT no_doc, file, tgl_upload, status, no_drf, doc_type
                                      FROM docu 
                                      WHERE doc_type = 'Form' 
                                      AND STATUS IN ('Review', 'Approved')
                                      ORDER BY tgl_upload DESC, no_drf DESC 
                                      LIMIT 3";
                        $res_form = mysqli_query($link, $query_form) or die(mysqli_error($link));
                        ?>
                        <td>Form</td><td>:</td>
                        <td>
                            <?php 
                            $count = 0;
                            while ($data = mysqli_fetch_array($res_form)) { 
                                if ($count > 0) echo ', ';
                                $status_badge = '';
                                if ($data['status'] == 'Approved') {
                                    $status_badge = ' <span class="label label-success">Approved</span>';
                                } else if ($data['status'] == 'Review') {
                                    $status_badge = ' <span class="label label-info">Review</span>';
                                }
                                
                                // ✅ Gunakan findDocumentPath()
                                $docPath = findDocumentPath($data['file'], $data['doc_type'], $data['no_drf']);
                            ?>
                                <a href="<?php echo htmlspecialchars($docPath); ?>" 
                                   title="<?php echo htmlspecialchars($data['tgl_upload']); ?>">
                                    <?php echo htmlspecialchars($data['no_doc']); ?>
                                </a><?php echo $status_badge; ?>
                            <?php 
                                $count++;
                            } 
                            if ($count == 0) {
                                echo '<em class="text-muted">No documents available</em>';
                            }
                            ?>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

</body>
</html>
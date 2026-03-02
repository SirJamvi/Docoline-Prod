<?php
/**
 * ============================================================================
 * CLEANUP: Pindahkan SEMUA file dari documents/document/ ke documents/ (ROOT)
 * ============================================================================
 * HANYA memindahkan file FISIK dari folder documents/document/
 * SEMUA file dipindah ke documents/ (root), BUKAN ke subfolder by type
 * 
 * File lain (yang sudah rapi di subfolder) TIDAK DIUBAH!
 * ============================================================================
 */

session_start();
include 'koneksi.php';

if (!isset($_SESSION['state']) || $_SESSION['state'] !== 'Admin') {
    die('❌ Admin only!');
}

$DRY_RUN = isset($_GET['mode']) && $_GET['mode'] === 'migrate' ? false : true;
$BATCH_SIZE = isset($_GET['batch']) ? (int)$_GET['batch'] : 50;

?>
<!DOCTYPE html>
<html>
<head>
    <title>Cleanup documents/document/ to Root</title>
    <meta charset="utf-8">
    <link href="bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { padding: 20px; background: #f5f5f5; font-family: Arial, sans-serif; }
        .container { max-width: 1400px; background: white; padding: 30px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .log-entry { padding: 10px; margin: 3px 0; border-radius: 4px; font-family: 'Courier New', monospace; font-size: 12px; border-left: 4px solid; }
        .log-success { background: #d4edda; border-color: #28a745; color: #155724; }
        .log-error { background: #f8d7da; border-color: #dc3545; color: #721c24; }
        .log-skip { background: #fff3cd; border-color: #ffc107; color: #856404; }
        .log-info { background: #d1ecf1; border-color: #17a2b8; color: #0c5460; }
        .log-warning { background: #fff3cd; border-color: #ff9800; color: #856404; }
        .stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 15px; margin: 20px 0; }
        .stat-card { padding: 20px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); border-radius: 8px; text-align: center; color: white; }
        .stat-card.success { background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%); }
        .stat-card.warning { background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%); }
        .stat-number { font-size: 36px; font-weight: bold; }
        .stat-label { font-size: 13px; opacity: 0.9; margin-top: 5px; }
        .log-container { max-height: 600px; overflow-y: auto; border: 2px solid #dee2e6; padding: 15px; background: #f8f9fa; border-radius: 8px; }
        .file-path { background: #e3f2fd; padding: 2px 6px; border-radius: 3px; font-family: monospace; font-size: 11px; }
        h2 { color: #333; }
    </style>
</head>
<body>

<div class="container">
    <h2>🧹 Move Files from <code>documents/document/</code> to <code>documents/</code> (ROOT)</h2>
    <p class="text-muted">Memindahkan semua file ke documents/ (root). <strong>File di subfolder lain tidak akan diubah!</strong></p>
    <div class="alert alert-warning">
        <strong>⚠️ PERHATIAN:</strong> Semua file akan dipindah ke <code>documents/</code> langsung (BUKAN ke subfolder by type)
    </div>
    
    <?php if ($DRY_RUN): ?>
        <div class="alert alert-info">
            <strong>🔍 MODE: PREVIEW</strong> - Simulasi saja, tidak ada file yang dipindah<br>
            <a href="?mode=migrate&batch=<?php echo $BATCH_SIZE; ?>" class="btn btn-success btn-sm" onclick="return confirm('⚠️ Yakin mulai migrasi?\n\nPastikan sudah BACKUP!')">▶️ Mulai Migrasi Sesungguhnya</a>
        </div>
    <?php else: ?>
        <div class="alert alert-warning">
            <strong>⚠️ MODE: LIVE MIGRATION</strong> - File sedang dipindahkan!<br>
            <a href="?mode=preview" class="btn btn-secondary btn-sm">🔙 Back to Preview</a>
        </div>
    <?php endif; ?>

<?php

// ========== FUNCTIONS ==========

// Remove prefix like (1), (2), etc
function removeNumericPrefix($filename) {
    return preg_replace('/^\(\d+\)/', '', $filename);
}

// ========== SCAN PHYSICAL FOLDER ==========

$source_folder = 'documents/document/';
$target_folder = 'documents/';

if (!is_dir($source_folder)) {
    die('<div class="alert alert-danger">❌ Folder <code>documents/document/</code> tidak ditemukan!</div></div></body></html>');
}

// Get all files in documents/document/
$physical_files = [];
$files = scandir($source_folder);
foreach ($files as $file) {
    if ($file !== '.' && $file !== '..' && is_file($source_folder . $file)) {
        $physical_files[] = $file;
    }
}

$total_files = count($physical_files);

// Pagination
$start = isset($_GET['start']) ? (int)$_GET['start'] : 0;
$files_batch = array_slice($physical_files, $start, $BATCH_SIZE);

$stats = [
    'success' => 0,
    'skipped' => 0,
    'errors' => 0,
    'no_db_record' => 0,
    'prefix_matched' => 0
];

?>

<div class="stats">
    <div class="stat-card">
        <div class="stat-number"><?php echo number_format($total_files); ?></div>
        <div class="stat-label">Total Files in documents/document/</div>
    </div>
    <div class="stat-card success">
        <div class="stat-number"><?php echo count($files_batch); ?></div>
        <div class="stat-label">Processing Now</div>
    </div>
    <div class="stat-card warning">
        <div class="stat-number"><?php echo $start; ?></div>
        <div class="stat-label">Already Processed</div>
    </div>
</div>

<div style="background: #e9ecef; height: 30px; border-radius: 15px; overflow: hidden; margin: 20px 0;">
    <div style="height: 100%; background: linear-gradient(90deg, #667eea 0%, #764ba2 100%); width: <?php echo ($total_files > 0) ? round(($start / $total_files) * 100) : 0; ?>%; display: flex; align-items: center; justify-content: center; color: white; font-weight: bold;">
        <?php echo ($total_files > 0) ? round(($start / $total_files) * 100) : 0; ?>%
    </div>
</div>

<h4>📝 Processing Log:</h4>
<div class="log-container">

<?php

foreach ($files_batch as $filename) {
    $source_path = $source_folder . $filename;
    
    // ✅ TARGET: Langsung ke documents/ (ROOT)
    $target_path = $target_folder . $filename;
    
    // Query database untuk cari doc_type file ini
    $escaped_filename = mysqli_real_escape_string($link, $filename);
    
    // IMPROVED: Also try without prefix (1), (2), etc
    $filename_without_prefix = removeNumericPrefix($filename);
    $escaped_filename_no_prefix = mysqli_real_escape_string($link, $filename_without_prefix);
    
    // Try multiple patterns
    $sql = "SELECT no_drf, doc_type, file FROM docu 
            WHERE file = '$escaped_filename'
            OR file = 'document/$escaped_filename'
            OR file = 'documents/document/$escaped_filename'
            OR file LIKE '%$escaped_filename'";
    
    // Add search without prefix if different
    if ($filename !== $filename_without_prefix) {
        $sql .= " OR file = '$escaped_filename_no_prefix'
                  OR file = 'document/$escaped_filename_no_prefix'
                  OR file = 'documents/document/$escaped_filename_no_prefix'
                  OR file LIKE '%$escaped_filename_no_prefix'";
    }
    
    $sql .= " LIMIT 1";
    
    $result = mysqli_query($link, $sql);
    
    if (!$result || mysqli_num_rows($result) == 0) {
        $stats['no_db_record']++;
        echo '<div class="log-entry log-error">
                ❌ NO DATABASE RECORD: <span class="file-path">' . htmlspecialchars($filename) . '</span><br>
                &nbsp;&nbsp;&nbsp;&nbsp;File exists physically but not in database!';
        
        if ($filename !== $filename_without_prefix) {
            echo '<br>&nbsp;&nbsp;&nbsp;&nbsp;💡 Tried without prefix: <span class="file-path">' . htmlspecialchars($filename_without_prefix) . '</span>';
        }
        
        echo '</div>';
        continue;
    }
    
    $row = mysqli_fetch_assoc($result);
    $no_drf = $row['no_drf'];
    $doc_type = trim($row['doc_type']);
    $file_in_db = trim($row['file']);
    
    // Check if matched without prefix
    $matched_without_prefix = ($filename !== $filename_without_prefix && strpos($file_in_db, $filename_without_prefix) !== false);
    
    if ($matched_without_prefix) {
        $stats['prefix_matched']++;
    }
    
    // Check if target already exists
    if (file_exists($target_path)) {
        $stats['skipped']++;
        echo '<div class="log-entry log-skip">
                ⏭️ SKIP (target exists): <span class="file-path">' . htmlspecialchars($filename) . '</span><br>
                &nbsp;&nbsp;&nbsp;&nbsp;DRF ' . $no_drf . ' (' . htmlspecialchars($doc_type) . ')
              </div>';
        continue;
    }
    
    // Migrate file
    if ($DRY_RUN) {
        $stats['success']++;
        $log_class = $matched_without_prefix ? 'log-warning' : 'log-info';
        $prefix_indicator = $matched_without_prefix ? '🔧 [PREFIX MATCHED] ' : '🔍 [PREVIEW] ';
        
        echo '<div class="log-entry ' . $log_class . '">
                ' . $prefix_indicator . '<span class="file-path">' . htmlspecialchars($filename) . '</span><br>
                &nbsp;&nbsp;&nbsp;&nbsp;DRF: ' . $no_drf . ' | Type: ' . htmlspecialchars($doc_type) . '<br>';
        
        if ($matched_without_prefix) {
            echo '&nbsp;&nbsp;&nbsp;&nbsp;DB has: <span class="file-path">' . htmlspecialchars($file_in_db) . '</span><br>';
        }
        
        echo '&nbsp;&nbsp;&nbsp;&nbsp;Will move to: <span class="file-path">' . htmlspecialchars($target_path) . '</span>
              </div>';
    } else {
        // ACTUAL MOVE
        if (@rename($source_path, $target_path)) {
            // Update database with correct path
            $new_db_value = mysqli_real_escape_string($link, $target_path);
            $update_sql = "UPDATE docu SET file = '$new_db_value' WHERE no_drf = $no_drf";
            mysqli_query($link, $update_sql);
            
            $stats['success']++;
            $log_class = $matched_without_prefix ? 'log-warning' : 'log-success';
            $prefix_indicator = $matched_without_prefix ? '🔧 [PREFIX MATCHED] ' : '✅ ';
            
            echo '<div class="log-entry ' . $log_class . '">
                    ' . $prefix_indicator . 'MOVED: <span class="file-path">' . htmlspecialchars($filename) . '</span><br>
                    &nbsp;&nbsp;&nbsp;&nbsp;DRF: ' . $no_drf . ' | Type: ' . htmlspecialchars($doc_type) . '<br>';
            
            if ($matched_without_prefix) {
                echo '&nbsp;&nbsp;&nbsp;&nbsp;DB updated from: <span class="file-path">' . htmlspecialchars($file_in_db) . '</span><br>';
            }
            
            echo '&nbsp;&nbsp;&nbsp;&nbsp;To: <span class="file-path">' . htmlspecialchars($target_path) . '</span>
                  </div>';
        } else {
            $stats['errors']++;
            echo '<div class="log-entry log-error">❌ MOVE FAILED: ' . htmlspecialchars($filename) . '</div>';
        }
    }
    
    if (ob_get_level() > 0) ob_flush();
    flush();
}

?>

</div>

<div class="stats">
    <div class="stat-card success">
        <div class="stat-number"><?php echo $stats['success']; ?></div>
        <div class="stat-label">✅ Success</div>
    </div>
    <div class="stat-card warning">
        <div class="stat-number"><?php echo $stats['skipped']; ?></div>
        <div class="stat-label">⏭️ Skipped</div>
    </div>
    <div class="stat-card" style="background: linear-gradient(135deg, #ff6b6b 0%, #c92a2a 100%);">
        <div class="stat-number"><?php echo $stats['errors']; ?></div>
        <div class="stat-label">❌ Errors</div>
    </div>
    <div class="stat-card" style="background: linear-gradient(135deg, #ffa500 0%, #ff6347 100%);">
        <div class="stat-number"><?php echo $stats['no_db_record']; ?></div>
        <div class="stat-label">🔍 No DB Record</div>
    </div>
    <div class="stat-card" style="background: linear-gradient(135deg, #9c27b0 0%, #673ab7 100%);">
        <div class="stat-number"><?php echo $stats['prefix_matched']; ?></div>
        <div class="stat-label">🔧 Prefix Matched</div>
    </div>
</div>

<?php
$next_start = $start + $BATCH_SIZE;
$remaining = $total_files - $next_start;

if ($next_start < $total_files):
?>
    <div class="alert alert-info" style="margin-top: 30px;">
        <h5>📊 Progress</h5>
        <p><strong><?php echo number_format(min($next_start, $total_files)); ?></strong> / <strong><?php echo number_format($total_files); ?></strong> files processed</p>
        <p><strong><?php echo number_format($remaining); ?></strong> files remaining</p>
        <a href="?mode=<?php echo $DRY_RUN ? 'preview' : 'migrate'; ?>&batch=<?php echo $BATCH_SIZE; ?>&start=<?php echo $next_start; ?>" 
           class="btn btn-primary btn-lg">
            ▶️ Process Next <?php echo min($BATCH_SIZE, $remaining); ?> Files
        </a>
    </div>
<?php else: ?>
    <div class="alert alert-success" style="margin-top: 30px;">
        <h4>🎉 Selesai!</h4>
        <p>Semua file di folder <code>documents/document/</code> sudah diproses!</p>
        
        <?php if ($stats['prefix_matched'] > 0): ?>
            <div class="alert alert-warning">
                <strong>⚠️ Perhatian:</strong> Ada <strong><?php echo $stats['prefix_matched']; ?></strong> file yang matched dengan menghapus prefix (1), (2), dll.<br>
                Database akan diupdate dengan nama file fisik yang sebenarnya.
            </div>
        <?php endif; ?>
        
        <?php if ($DRY_RUN): ?>
            <hr>
            <p><strong>Ini masih PREVIEW mode.</strong></p>
            <a href="?mode=migrate&batch=<?php echo $BATCH_SIZE; ?>" class="btn btn-success btn-lg" onclick="return confirm('⚠️ MULAI MIGRASI SESUNGGUHNYA?\n\nPastikan:\n✅ Sudah backup database\n✅ Sudah backup folder documents/')">
                🚀 Start Real Migration
            </a>
        <?php else: ?>
            <p><strong>✅ Folder sudah rapi!</strong></p>
            <p>Semua file sudah dipindah ke <code>documents/</code> (root)</p>
            <a href="search.php" class="btn btn-primary">Go to Search</a>
            <a href="documents.php" class="btn btn-secondary">Go to Documents</a>
        <?php endif; ?>
    </div>
<?php endif; ?>

<div style="margin-top: 40px; padding-top: 30px; border-top: 3px solid #dee2e6;">
    <h5>⚙️ Batch Size:</h5>
    <a href="?mode=preview&batch=20" class="btn btn-sm btn-outline-secondary">20 files</a>
    <a href="?mode=preview&batch=50" class="btn btn-sm btn-outline-secondary">50 files</a>
    <a href="?mode=preview&batch=100" class="btn btn-sm btn-outline-secondary">100 files</a>
    <a href="?mode=preview&batch=500" class="btn btn-sm btn-outline-secondary">500 files</a>
    <br><br>
    <a href="documents.php" class="btn btn-secondary">🔙 Back</a>
</div>

</div>

</body>
</html>
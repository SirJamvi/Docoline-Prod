<?php
include 'header.php';
include 'koneksi.php';
extract($_REQUEST);
?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Strict//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-strict.dtd">

<head profile="http://www.google.com">
<html>
<br /><br /><br /><br /><br /><br /><br />

<?php
include ('koneksi.php');
$nodoc = isset($nodoc) ? $nodoc : '';
$section = isset($section) ? $section : '';

if (isset($_POST['upload'])) {
    extract($_REQUEST);
    
    // ===== 🔥 MODIFIED: Check apakah ada file yang diupload =====
    $hasNewFile = isset($_FILES['baru']) && 
                  $_FILES['baru']['error'] === UPLOAD_ERR_OK && 
                  !empty($_FILES['baru']['name']);
    
    $nma_file = ''; // Inisialisasi nama file
    
    // ===== SCENARIO 1: Ada file baru yang diupload =====
    if ($hasNewFile) {
        $tmp_file = $_FILES['baru']['tmp_name'];
        $nma_file = $_FILES['baru']['name'];
        
        // ✅ FIXED: Sanitize filename
        $nma_file = preg_replace('/[^a-zA-Z0-9\-_\.]/', '_', $nma_file);
        
        // ✅ FIXED: Tentukan target folder berdasarkan DRF
        // DRF > 12967 → upload ke subfolder berdasarkan type
        // DRF <= 12967 → upload ke root folder documents/
        
        if (isset($drf) && $drf > 12967) {
            // ✅ NEW STRUCTURE: documents/[doc_type]/filename
            $safe_type = preg_replace('/[^A-Za-z0-9 _\-&]/', '', $type);
            $safe_type = str_replace(' ', '_', $safe_type);
            $target_dir = 'documents/' . $safe_type . '/';
            
            // Buat folder jika belum ada
            if (!is_dir($target_dir)) {
                mkdir($target_dir, 0755, true);
            }
            
            $upload_path = $target_dir . $nma_file;
            
        } else {
            // ✅ OLD STRUCTURE: Gunakan logic lama untuk backward compatibility
            
            if (($nodoc == 'QC-ML-001' or $nodoc == 'QC-ML-002' or $nodoc == 'QC-ML-003' or 
                 $nodoc == 'QC-ML-004' or $nodoc == 'QC-ML-005' or $nodoc == 'QC-ML-006' or 
                 $nodoc == 'QC-ML-007' or $nodoc == 'QC-ML008') or $section == 'DCU') {
                
                $upload_path = "document/" . $nma_file;
                
            } else {
                // Upload berdasarkan type (struktur lama)
                if (isset($type)) {
                    if ($type == "WI") {
                        $upload_path = "WI/" . $nma_file;
                    } elseif ($type == "Form") {
                        $upload_path = "Form/" . $nma_file;
                    } elseif ($type == "Procedure") {
                        $upload_path = "Procedure/" . $nma_file;
                    } else {
                        // Default ke documents/
                        $upload_path = "documents/" . $nma_file;
                    }
                } else {
                    $upload_path = "documents/" . $nma_file;
                }
            }
        }
        
        // ✅ UPLOAD FILE
        if (move_uploaded_file($tmp_file, $upload_path)) {
            echo "File $nma_file berhasil diupload ke $upload_path<br>";
        } else {
            echo "<script>
                    alert('ERROR: File gagal diupload!\\nPath: $upload_path');
                    document.location='my_doc.php';
                  </script>";
            exit;
        }
    }
    
    // ===== 🔥 MODIFIED: UPDATE DATABASE BERDASARKAN STATUS =====
    
    // CASE 1: Status = Approved → Change to Secured
    if (isset($status) && $status == 'Approved') {
        if (isset($rev) && $rev == 'Cancel') {
            // Jika cancel, set status jadi Obsolete
            $query = "UPDATE docu SET status='Obsolete' WHERE no_drf=$drf";
            $hasil = mysqli_query($link, $query);
        } else {
            // ✅ Approved → Secured
            if ($hasNewFile && !empty($nma_file)) {
                // Jika ada file baru, update file dan status
                $query = "UPDATE docu SET status='Secured', file='$nma_file' WHERE no_drf=$drf";
            } else {
                // HANYA update status, file tetap sama
                $query = "UPDATE docu SET status='Secured' WHERE no_drf=$drf";
            }
            $hasil = mysqli_query($link, $query);
        }
    }
    
    // CASE 2: Status = Secured → Change to Obsolete
    else if (isset($status) && $status == 'Secured') {
        // ✅ MODIFIED: Secured → Obsolete (dengan atau tanpa file baru)
        if (($nodoc <> 'QC-ML-001' and $nodoc <> 'QC-ML-002' and $nodoc <> 'QC-ML-003' and 
             $nodoc <> 'QC-ML-004' and $nodoc <> 'QC-ML-005' and $nodoc <> 'QC-ML-006' and 
             $nodoc <> 'QC-ML-007' and $nodoc <> 'QC-ML008' and $nodoc <> 'DC-022') or 
             (isset($type) && $type <> 'External')) {
            
            if ($hasNewFile && !empty($nma_file)) {
                // Jika ada file baru, update file dan status
                $query = "UPDATE docu SET status='Obsolete', file='$nma_file' WHERE no_drf=$drf";
            } else {
                // HANYA update status, file tetap sama
                $query = "UPDATE docu SET status='Obsolete' WHERE no_drf=$drf";
            }
            echo $query . "<br>";
            $hasil = mysqli_query($link, $query);
            
        } else if ($section == 'DCU') {
            // Special case untuk DCU
            if ($hasNewFile && !empty($nma_file)) {
                $query = "UPDATE docu SET status='Obsolete', file='$nma_file' WHERE no_drf=$drf";
                $hasil = mysqli_query($link, $query);
            } else {
                $query = "UPDATE docu SET status='Obsolete' WHERE no_drf=$drf";
                $hasil = mysqli_query($link, $query);
            }
            echo "Document status updated to Obsolete<br>";
        } else {
            // Default case
            if ($hasNewFile && !empty($nma_file)) {
                $query = "UPDATE docu SET status='Obsolete', file='$nma_file' WHERE no_drf=$drf";
                $hasil = mysqli_query($link, $query);
            } else {
                $query = "UPDATE docu SET status='Obsolete' WHERE no_drf=$drf";
                $hasil = mysqli_query($link, $query);
            }
            echo "Document status updated to Obsolete<br>";
        }
    }
    
    // Display query untuk debugging
    if (isset($query)) {
        echo $query . "<br>";
    }
    
    // ✅ SUCCESS MESSAGE
    $message = 'Document Updated';
    if ($hasNewFile) {
        $message .= '\\nFile uploaded successfully: ' . $nma_file;
    } else {
        $message .= '\\nStatus updated (no new file uploaded)';
    }
    ?>
    
    <script language='javascript'>
        alert('<?php echo $message; ?>');
        document.location='my_doc.php';
    </script>
    
    <?php
}
?>

</html>
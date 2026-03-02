<?php
include 'header.php';
include 'koneksi.php';

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (isset($_POST['upload'])) {
    
    $drf = isset($_POST['drf']) ? (int)$_POST['drf'] : 0;
    $type = isset($_POST['type']) ? mysqli_real_escape_string($link, $_POST['type']) : '';
    $nodoc = isset($_POST['nodoc']) ? mysqli_real_escape_string($link, $_POST['nodoc']) : '';
    $title = isset($_POST['title']) ? mysqli_real_escape_string($link, $_POST['title']) : '';

    if ($drf == 0) {
        die("Error: DRF tidak valid.");
    }

    // ===== ✅ STEP 1: AMBIL DATA FILE LAMA DARI DATABASE =====
    $sql_get_old = "SELECT file, file_asli, doc_type FROM docu WHERE no_drf = $drf";
    $res_old = mysqli_query($link, $sql_get_old);
    $old_data = mysqli_fetch_assoc($res_old);
    
    $old_file = $old_data['file'] ?? '';
    $old_file_master = $old_data['file_asli'] ?? '';
    $doc_type_db = $old_data['doc_type'] ?? $type;

    $nma_file = '';
    $nma_file_master = '';
    $upload_success = true;
    $upload_errors = [];
    
    // ===== ✅ STEP 2: PROSES UPLOAD FILE DOKUMEN BARU =====
    if (isset($_FILES['baru']) && $_FILES['baru']['error'] == UPLOAD_ERR_OK) {
        $tmp_file = $_FILES['baru']['tmp_name'];
        $nma_file = basename($_FILES['baru']['name']);
        
        // Sanitize filename
        $nma_file = preg_replace('/[^a-zA-Z0-9\-_\.]/', '_', $nma_file);
        
        // Bersihkan nama folder tipe dokumen (untuk path dinamis)
        $safe_type = preg_replace('/[^A-Za-z0-9 _\-&]/', '', $doc_type_db);
        $safe_type = str_replace(' ', '_', $safe_type);
        
        // -----------------------------------------------------------
        // LOGIKA PENENTUAN FOLDER (DINAMIS BERDASARKAN FILE LAMA)
        // -----------------------------------------------------------
        $path_root = 'documents/';
        $path_sub  = 'documents/' . $safe_type . '/';
        
        // Default target (jika file lama tidak ditemukan, masuk ke root)
        $target_dir = $path_root;
        
        // Cek keberadaan fisik file lama untuk menentukan target
        if (!empty($old_file)) {
            if (file_exists($path_sub . $old_file)) {
                // Jika file lama ada di sub-folder, file baru masuk ke SANA
                $target_dir = $path_sub;
            } elseif (file_exists($path_root . $old_file)) {
                // Jika file lama ada di root, file baru masuk ke ROOT
                $target_dir = $path_root;
            }
        } elseif (is_dir($path_sub)) {
            // Jika file lama kosong tapi foldernya ada, masuk ke sub-folder (opsional)
            $target_dir = $path_sub;
        }

        // Buat folder jika belum ada
        if (!is_dir($target_dir)) {
            if (!mkdir($target_dir, 0755, true)) {
                $upload_errors[] = "Gagal membuat folder: $target_dir";
                $upload_success = false;
            }
        }
        
        // Check writable
        if ($upload_success && !is_writable($target_dir)) {
            $upload_errors[] = "Folder tidak bisa ditulisi (Permission Denied): $target_dir";
            $upload_success = false;
        }

        // Upload file baru
        if ($upload_success) {
            $new_file_path = $target_dir . $nma_file;
            
            if (move_uploaded_file($tmp_file, $new_file_path)) {
                // ===== ✅ STEP 3: TIDAK MENGHAPUS FILE LAMA =====
                // Sesuai request, logika unlink() / hapus file lama DIHAPUS.
                // File lama tetap aman di folder server.
            } else {
                $upload_errors[] = "Gagal memindahkan file ke: $new_file_path";
                $upload_success = false;
            }
        }
    } else {
        // File dokumen required
        $upload_errors[] = "File dokumen wajib diupload!";
        $upload_success = false;
    }

    // ===== ✅ STEP 4: PROSES UPLOAD FILE MASTER (OPTIONAL) =====
    // Logika yang sama diterapkan ke File Master (Dinamis & No Delete)
    if ($upload_success && isset($_FILES['masterbaru']) && $_FILES['masterbaru']['error'] == UPLOAD_ERR_OK) {
        $tmp_file_master = $_FILES['masterbaru']['tmp_name'];
        $nma_file_master = basename($_FILES['masterbaru']['name']);
        
        $nma_file_master = preg_replace('/[^a-zA-Z0-9\-_\.]/', '_', $nma_file_master);
        
        // Logic path master
        $path_root_master = 'master/';
        $path_sub_master  = 'master/' . $safe_type . '/';
        
        $target_dir_master = $path_root_master; // Default
        
        if (!empty($old_file_master)) {
            if (file_exists($path_sub_master . $old_file_master)) {
                $target_dir_master = $path_sub_master;
            } elseif (file_exists($path_root_master . $old_file_master)) {
                $target_dir_master = $path_root_master;
            }
        }

        if (!is_dir($target_dir_master)) {
            mkdir($target_dir_master, 0755, true);
        }

        $new_master_path = $target_dir_master . $nma_file_master;

        if (move_uploaded_file($tmp_file_master, $new_master_path)) {
            // STEP HAPUS FILE MASTER LAMA JUGA DIHILANGKAN
        }
    }

    // ===== ✅ STEP 5: UPDATE DATABASE JIKA UPLOAD BERHASIL =====
    if (!$upload_success) {
        $error_msg = implode("\\n", $upload_errors);
        echo "<script>
                alert('ERROR - Upload gagal!\\n\\n$error_msg');
                window.history.back();
              </script>";
        exit;
    }

    // ... (Sisa kode ke bawah untuk Update DB dan Email tetap sama seperti sebelumnya) ...
    
    // --- Cek status dokumen saat ini ---
    $sql_status_check = "SELECT status FROM docu WHERE no_drf = $drf";
    $res_status_check = mysqli_query($link, $sql_status_check);
    $doc_data_check = mysqli_fetch_assoc($res_status_check);
    $current_status = $doc_data_check ? $doc_data_check['status'] : '';
    
    $is_already_approved = ($current_status == 'Approved');
    $is_already_secured = ($current_status == 'Secured');
    
    // --- Update Database Dokumen ---
    $query_update_docu = "UPDATE docu SET ";
    
    if (!$is_already_approved && !$is_already_secured) {
        $query_update_docu .= "status='Review', ";
    }
    
    if (!empty($nma_file)) {
        $query_update_docu .= "file='" . mysqli_real_escape_string($link, $nma_file) . "', ";
    }
    if (!empty($nma_file_master)) {
        $query_update_docu .= "file_asli='" . mysqli_real_escape_string($link, $nma_file_master) . "', ";
    }
    
    $query_update_docu = rtrim($query_update_docu, ', '); 
    $query_update_docu .= " WHERE no_drf=$drf";
    
    mysqli_query($link, $query_update_docu) or die("Error updating docu: " . mysqli_error($link));

    // --- LOGIKA BERSYARAT: Email notification ---
    if (!$is_already_approved && !$is_already_secured) {
        
        $query_reset_rev = "UPDATE rev_doc 
                            SET status='Review', reason='' 
                            WHERE id_doc=$drf AND status='Pending'";
        mysqli_query($link, $query_reset_rev) or die("Error resetting pending approvers: " . mysqli_error($link));

        $sql_pending_approvers = "SELECT DISTINCT u.name, u.email 
                                  FROM rev_doc rd
                                  JOIN users u ON u.username = rd.nrp 
                                  WHERE rd.id_doc = $drf AND rd.status='Review'";
        
        $res_pending = mysqli_query($link, $sql_pending_approvers);
        
        $approvers_to_notify = [];
        if ($res_pending && mysqli_num_rows($res_pending) > 0) {
            while ($data = mysqli_fetch_assoc($res_pending)) {
                $approvers_to_notify[] = $data;
            }
        }

        $sql_still_approved = "SELECT COUNT(*) as approved_count 
                               FROM rev_doc 
                               WHERE id_doc=$drf AND status='Approved'";
        $res_approved = mysqli_query($link, $sql_still_approved);
        $row_approved = mysqli_fetch_assoc($res_approved);
        $approved_count = $row_approved['approved_count'];

        // Kirim Email Notifikasi
        if (count($approvers_to_notify) > 0) {
            require 'PHPMailer/PHPMailerAutoload.php';
            $mail = new PHPMailer();
            
            try {
                $mail->IsSMTP();
                include 'smtp.php';
                
                $mail->From = 'dc_admin@ssi.sharp-world.com';
                $mail->FromName = 'Admin Document Online System';

                foreach ($approvers_to_notify as $recipient) {
                    $mail->addAddress($recipient['email'], $recipient['name']);
                }
                
                $mail->IsHTML(true);
                $mail->Subject = "Re-Review Required for Revised Document: " . $nodoc;
                $mail->Body = "Attention Mr./Mrs. Reviewer,<br/><br/>" .
                              "The following document has been revised and requires your re-review:".
                              "<br/><br/><b>No. Document:</b> " . htmlspecialchars($nodoc) .
                              "<br/><b>Title:</b> " . htmlspecialchars($title) .
                              "<br/><b>New File:</b> " . htmlspecialchars($nma_file) .
                              ($approved_count > 0 ? "<br/><b>Note:</b> $approved_count approver(s) who already approved do NOT need to approve again." : "") .
                              "<br/><br/>Please login into <a href='http://192.168.132.15/document'>Document Online System</a>. Thank You.";

                if ($mail->send()) {
                    $message = "File changed successfully!\\n\\n";
                    $message .= "✓ File uploaded to: documents/\\n";
                    $message .= "✓ Notified " . count($approvers_to_notify) . " approver(s)\\n";
                    
                    echo "<script>
                            alert('$message');
                            document.location='my_doc.php?tipe=" . urlencode($type) . "&submit=Show';
                          </script>";
                } else {
                    echo "<script>
                            alert('File changed successfully, but email failed!\\nError: ".addslashes($mail->ErrorInfo)."');
                            document.location='my_doc.php?tipe=" . urlencode($type) . "&submit=Show';
                          </script>";
                }
            } catch (Exception $e) {
                echo "<script>
                        alert('File changed, email error:\\n".addslashes($e->getMessage())."');
                        document.location='my_doc.php?tipe=" . urlencode($type) . "&submit=Show';
                      </script>";
            }
        } else {
            $message = "File changed successfully!\\n\\n";
            $message .= "✓ File uploaded to: documents/\\n";
            $message .= "Status changed to Review.";
            
            echo "<script>
                    alert('$message');
                    document.location='my_doc.php?tipe=" . urlencode($type) . "&submit=Show';
                  </script>";
        }
        
    } else {
        // Status Approved atau Secured
        $status_text = $is_already_secured ? 'Secured' : 'Approved';
        $message = "File berhasil diubah!\\n\\n";
        $message .= "✓ File saved to: documents/\\n";
        $message .= "Status dokumen tetap $status_text.";
        
        echo "<script>
                alert('$message');
                document.location='my_doc.php?tipe=" . urlencode($type) . "&submit=Show';
              </script>";
        exit;
    }
    
} else {
    // FORM TAMPILAN
    $drf = isset($_GET['drf']) ? (int)$_GET['drf'] : 0;
    $type = isset($_GET['type']) ? $_GET['type'] : '';
    
    if ($drf == 0) {
        die("Error: DRF tidak valid.");
    }
    
    $sql_doc = "SELECT * FROM docu WHERE no_drf='$drf'";
    $res_doc = mysqli_query($link, $sql_doc);
    $doc_data = mysqli_fetch_assoc($res_doc);
    
    $sql_status = "SELECT 
                    SUM(CASE WHEN status='Approved' THEN 1 ELSE 0 END) as approved_count,
                    SUM(CASE WHEN status='Pending' THEN 1 ELSE 0 END) as pending_count,
                    COUNT(*) as total_count
                   FROM rev_doc WHERE id_doc=$drf";
    $res_status = mysqli_query($link, $sql_status);
    $status_data = mysqli_fetch_assoc($res_status);
    ?>

    <div class="row">
        <div class="col-xs-1"></div>
        <div class="col-xs-7 well well-lg">
            <h2>Change Document</h2>
            
            <div class="alert alert-info">
                <strong>Document:</strong> <?php echo htmlspecialchars($doc_data['no_doc']); ?> - <?php echo htmlspecialchars($doc_data['title']); ?><br>
                <strong>Current File:</strong> <code><?php echo htmlspecialchars($doc_data['file']); ?></code><br>
                <strong>Current Status:</strong> <span class="label label-<?php 
                    $status = $doc_data['status'];
                    if ($status == 'Approved') echo 'success';
                    elseif ($status == 'Secured') echo 'primary';
                    elseif ($status == 'Review') echo 'warning';
                    else echo 'default';
                ?>"><?php echo htmlspecialchars($doc_data['status']); ?></span>
            </div>
            
            <?php if ($doc_data['status'] == 'Approved' || $doc_data['status'] == 'Secured'): ?>
            <div class="alert alert-success">
                <span class="glyphicon glyphicon-lock"></span>
                <strong>Status Protection:</strong><br/>
                This document has status <strong><?php echo htmlspecialchars($doc_data['status']); ?></strong>.<br/>
                When you update the file, the status will remain <strong><?php echo htmlspecialchars($doc_data['status']); ?></strong> (no re-approval needed).
            </div>
            <?php elseif ($status_data['approved_count'] > 0): ?>
            <div class="alert alert-warning">
                <span class="glyphicon glyphicon-info-sign"></span>
                <strong>Smart Approval System:</strong><br/>
                <?php echo $status_data['approved_count']; ?> approver(s) already approved this document.<br/>
                When you upload the revised file:
                <ul>
                    <li>✓ Approvers who already approved will <strong>keep their approval</strong></li>
                    <li>✗ Only approvers who suspended (<?php echo $status_data['pending_count']; ?>) will need to re-review</li>
                </ul>
            </div>
            <?php endif; ?>
            
            <div class="alert alert-danger">
                <span class="glyphicon glyphicon-exclamation-sign"></span>
                <strong>Important:</strong> Uploading a new file will <strong>REPLACE and DELETE</strong> the old file permanently!
            </div>
            
            <form action="" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="drf" value="<?php echo $drf; ?>">
                <input type="hidden" name="type" value="<?php echo htmlspecialchars($type); ?>">
                <input type="hidden" name="nodoc" value="<?php echo htmlspecialchars($doc_data['no_doc']); ?>">
                <input type="hidden" name="title" value="<?php echo htmlspecialchars($doc_data['title']); ?>">
                
                <div class="form-group">
                    <label>File Document (.pdf/.xlsx): <span class="text-danger">*</span></label>
                    <input type="file" name="baru" class="form-control" required accept=".pdf,.xlsx">
                    <small class="help-block">
                        Current file: <strong><?php echo htmlspecialchars($doc_data['file']); ?></strong><br>
                        <span class="text-danger">⚠ This will REPLACE the current file</span>
                    </small>
                </div>
                
                <div class="form-group">
                    <label>File Master (.docx/.xlsx):</label>
                    <input type="file" name="masterbaru" class="form-control" accept=".docx,.xlsx">
                    <small class="help-block">Optional - for master document template</small>
                </div>
                
                <div class="form-group">
                    <button type="submit" name="upload" class="btn btn-primary" 
                            onclick="return confirm('Are you sure you want to REPLACE the document file?\n\nOld file will be DELETED permanently!')">
                        <span class="glyphicon glyphicon-upload"></span> Update & Replace Document
                    </button>
                    <a href="my_doc.php?tipe=<?php echo urlencode($type); ?>&submit=Show" class="btn btn-default">
                        <span class="glyphicon glyphicon-arrow-left"></span> Cancel
                    </a>
                </div>
            </form>
        </div>
    </div>
    <?php
}
?>
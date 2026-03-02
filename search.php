<?php
// ===== DEBUGGING ON: REMOVE THESE LINES IN PRODUCTION =====
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
// ==========================================================

/**
 * ================================================================
 * FILE: search.php
 * UPDATED: Renamed form parameters to match search_logic.php fix
 *   - 'drf'     → 'search_drf'
 *   - 'section' → 'search_section'
 * ================================================================
 */

// 1. LOAD THE BRAIN
require_once __DIR__ . '/Includes/search_logic.php';

// 2. LOAD HEADER
if (!$isLoggedIn) {
    if (file_exists('header_public.php')) {
        include('header_public.php');
    } else {
        include('header.php');
    }
} else {
    include('header.php');
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Search Dokumen</title>

    <link href="bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="jquery-ui-1.10.3/themes/base/jquery.ui.all.css">
    <script src="bootstrap/js/jquery.min.js"></script>
    <script src="bootstrap/js/bootstrap.min.js"></script>
    <script src="jquery-ui-1.10.3/ui/jquery.ui.autocomplete.js"></script>

    <style>
        .search-card {
            background: #fff;
            border-radius: 8px;
            padding: 25px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            margin-bottom: 20px;
            border-top: 4px solid #428bca;
        }
        .search-header {
            border-bottom: 1px solid #eee;
            padding-bottom: 15px;
            margin-bottom: 20px;
        }
        .search-header h4 {
            margin: 0;
            font-weight: 600;
            color: #333;
        }
        .form-group label {
            font-size: 12px;
            text-transform: uppercase;
            color: #777;
            letter-spacing: 0.5px;
            margin-bottom: 5px;
        }
        .form-control {
            border-radius: 4px;
            box-shadow: none;
            border: 1px solid #ddd;
            height: 38px;
        }
        .form-control:focus {
            border-color: #428bca;
            box-shadow: 0 0 5px rgba(66, 139, 202, 0.2);
        }
        .action-area {
            background-color: #f9f9f9;
            margin: 20px -25px -25px -25px;
            padding: 15px 25px;
            border-top: 1px solid #eee;
            border-radius: 0 0 8px 8px;
        }
        body {
            background-image: url("images/white.jpeg");
            background-color: #cccccc;
            background-repeat: no-repeat;
            background-attachment: fixed;
            padding-top: 120px;
        }
        .controls { margin-top: 10px; }
        .muted-small { font-size: 12px; color:#6c757d; }
        .badge-info-custom {
            background-color: #f0f2f5; color: #555; border: 1px solid #e0e0e0;
            border-radius: 999px; padding: 6px 12px; font-weight: 600;
        }
        .table-modern { width: 100%; background: transparent; }
        .table-modern thead { background: #f8f9fa; position: sticky; top: 0; z-index: 2; }
        .table-modern thead th { border: 1px solid #ddd; padding: 8px; font-weight: 600; font-size: 13px; }
        .table-modern tbody td { border: 1px solid #ddd; padding: 6px 8px; font-size: 13px; vertical-align: middle; }
        .table-modern tbody tr:hover { background: rgba(0,0,0,0.03); }
        .btn-xs { padding: 2px 6px; font-size: 11px; margin: 1px; }
        thead th a { color: #000; text-decoration: none; display: block; padding: 4px; }
        thead th a:hover { background-color: rgba(0,0,0,0.05); text-decoration: none; }
        thead th.sortable { cursor: pointer; }
        @media(max-width:767px){
            body { padding-top: 150px; }
            .search-card { padding:12px; }
        }
    </style>

    <script>
    $(document).ready(function() {
        // FIX: Updated selector to match renamed input 'search_drf'
        $('input[name="search_drf"]').on('input', function() {
            this.value = this.value.replace(/[^0-9]/g, '');
        });
    });
    </script>
</head>
<body>

<div class="container">
    <div class="search-card">
        <div class="search-header">
            <h4><span class="glyphicon glyphicon-filter"></span> Filter Dokumen</h4>
        </div>

        <form id="searchForm" method="GET" action="" class="form-horizontal">
            <div class="row">
                <div class="col-md-4">
                    <div class="form-group">
                        <label>No Document</label>
                        <div class="input-group">
                            <span class="input-group-addon"><i class="glyphicon glyphicon-file"></i></span>
                            <input type="text" name="doc_no" class="form-control"
                                   value="<?php echo htmlspecialchars($doc_no_raw); ?>"
                                   placeholder="e.g DC-001">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Title</label>
                        <div class="input-group">
                            <span class="input-group-addon"><i class="glyphicon glyphicon-font"></i></span>
                            <input type="text" name="title" class="form-control"
                                   value="<?php echo htmlspecialchars($title); ?>"
                                   placeholder="Keyword title">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>DRF (No. DRF)</label>
                        <div class="input-group">
                            <span class="input-group-addon"><i class="glyphicon glyphicon-barcode"></i></span>
                            <!-- FIX: Renamed from 'drf' to 'search_drf' -->
                            <input type="text" name="search_drf" class="form-control"
                                   value="<?php echo htmlspecialchars($drf_search); ?>"
                                   placeholder="Only Numbers">
                        </div>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="form-group">
                        <label>Type Document</label>
                        <select name="doc_type" class="form-control">
                            <option value="">-- Semua Type --</option>
                            <?php foreach ($types as $dt): ?>
                                <option value="<?php echo htmlspecialchars($dt); ?>"
                                    <?php if($doc_type == $dt) echo 'selected'; ?>>
                                    <?php echo htmlspecialchars($dt); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Section / Department</label>
                        <!-- FIX: Renamed from 'section' to 'search_section' -->
                        <select name="search_section" class="form-control">
                            <option value="">-- Semua Section --</option>
                            <?php
                            if (!empty($sectionsList)) {
                                foreach ($sectionsList as $sec) {
                                    $selected = ($section_search == $sec['id_section']) ? 'selected' : '';
                                    echo '<option value="' . htmlspecialchars($sec['id_section']) . '" ' . $selected . '>'
                                            . htmlspecialchars($sec['id_section'] . ' - ' . $sec['sect_name'])
                                            . '</option>';
                                }
                            }
                            ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Status</label>
                        <select name="status" class="form-control">
                            <option value="">-- Semua Status --</option>
                            <?php
                            $statusOptions = ['Approve' => 'Approve', 'Review' => 'Review', 'Pending' => 'Pending', 'Obsolete' => 'Obsolete'];
                            foreach ($statusOptions as $val => $label) {
                                $selected = ($status_filter === $val) ? 'selected' : '';
                                echo '<option value="'.$val.'" '.$selected.'>'.$label.'</option>';
                            }
                            ?>
                        </select>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="form-group">
                        <label>Employee ID</label>
                        <div class="input-group">
                            <span class="input-group-addon"><i class="glyphicon glyphicon-user"></i></span>
                            <input type="text" name="empid" class="form-control"
                                   value="<?php echo htmlspecialchars($empid); ?>"
                                   placeholder="Employee ID">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-xs-6">
                            <div class="form-group" style="margin-right: 5px;">
                                <label>Month</label>
                                <select name="bulan" class="form-control">
                                    <option value="00">All</option>
                                    <?php
                                    $months = ['01'=>'Jan','02'=>'Feb','03'=>'Mar','04'=>'Apr','05'=>'May',
                                               '06'=>'Jun','07'=>'Jul','08'=>'Aug','09'=>'Sep','10'=>'Oct',
                                               '11'=>'Nov','12'=>'Dec'];
                                    foreach($months as $k=>$v){
                                        $sel = ($bulan == $k) ? 'selected' : '';
                                        echo "<option value=\"$k\" $sel>$v</option>";
                                    }
                                    ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-xs-6">
                            <div class="form-group" style="margin-left: 5px;">
                                <label>Year</label>
                                <select name="tahun" class="form-control">
                                    <option value="00">All</option>
                                    <?php
                                    for ($year = 2004; $year <= date('Y'); $year++):
                                        $sel = ($tahun == $year) ? 'selected' : '';
                                        echo "<option value=\"$year\" $sel>$year</option>";
                                    endfor;
                                    ?>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="action-area clearfix">
                <div class="pull-left">
                    <button type="submit" name="submit" class="btn btn-primary btn-lg">
                        <span class="glyphicon glyphicon-search"></span> Search
                    </button>
                    <a href="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" class="btn btn-default btn-lg">
                        <span class="glyphicon glyphicon-refresh"></span> Reset
                    </a>
                </div>

                <div class="pull-right" style="padding-top: 5px;">
                    <input type="hidden" id="perPageInput"    name="perPage"    value="<?php echo htmlspecialchars($currentPerPage); ?>">
                    <input type="hidden" id="sortInput"       name="sortby"     value="<?php echo htmlspecialchars($currentSortBy); ?>">
                    <input type="hidden" id="sortOrderInput"  name="sortorder"  value="<?php echo htmlspecialchars($currentSortOrder); ?>">

                    <span class="muted-small" style="margin-right: 10px;">Show:</span>
                    <div class="btn-group" role="group">
                        <?php
                        $perOptions = ['10','20','30','50','all'];
                        foreach ($perOptions as $opt) {
                            $label  = ($opt === 'all') ? 'All' : $opt;
                            $active = ($currentPerPage === $opt) ? ' btn-primary' : ' btn-default';
                            echo '<button type="button" data-per="'.$opt.'" class="btn btn-sm'.$active.'">'.$label.'</button>';
                        }
                        ?>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>

<?php if (isset($searchResults)): ?>
    <?php if ($totalRows > 0): ?>
        <div class="container">
            <div style="margin-bottom: 18px; padding: 0 15px;">
                <span class="badge-info-custom">Results</span>
                Menampilkan <strong><?php echo $startRow; ?></strong> -
                <strong><?php echo $endRow; ?></strong> dari
                <strong><?php echo $totalRows; ?></strong>
                <?php if (!empty($doc_no_raw)): ?>
                    <small class="muted-small">(Fuzzy search: "<?php echo htmlspecialchars($doc_no_raw); ?>")</small>
                <?php endif; ?>

                <?php if ($currentSortBy !== 'no_drf'):
                    $sortLabel   = $sortableColumns[$currentSortBy] ?? $currentSortBy;
                    $sortDirText = ($currentSortOrder === 'ASC') ? '(Ascending ↑)' : '(Descending ↓)';
                ?>
                <div style="margin-top: 8px; background: #e7f3ff; border-left: 4px solid #2196F3;
                            padding: 8px 12px; font-size: 12px; border-radius: 3px;">
                    <span class="glyphicon glyphicon-sort"></span>
                    <strong>Sorted by:</strong> <?php echo htmlspecialchars($sortLabel) . ' ' . $sortDirText; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="container">
            <div id="resultsContainer" style="padding:0 15px;">
                <div class="table-responsive">
                    <table class="table table-hover table-modern">
                        <thead>
                            <tr>
                                <th>No</th>
                                <?php
                                $cols = [
                                    'tgl_upload' => 'Date',   'no_doc'   => 'No Document',
                                    'no_rev'     => 'Rev',    'no_drf'   => 'DRF',
                                    'title'      => 'Title',  'status'   => 'Status',
                                    'doc_type'   => 'Type',   'process'  => 'Process',
                                    'section'    => 'Section'
                                ];
                                foreach($cols as $key => $label): ?>
                                    <th class="sortable">
                                        <a href="<?php echo generateSortLink($key, $currentSortBy, $currentSortOrder); ?>">
                                            <?php echo $label; ?>
                                            <?php echo getSortIcon($key, $currentSortBy, $currentSortOrder); ?>
                                        </a>
                                    </th>
                                <?php endforeach; ?>
                                <th>Device</th>
                                <th>Detail</th>
                                <?php if ($isAdmin): ?><th>Action</th><?php endif; ?>
                                <?php if ($isLoggedIn): ?><th>Evidence</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $i = $startRow;
                            while ($row = mysqli_fetch_assoc($searchResults)) {
                                $has_sos = !empty($row['sos_file']);
                                $fileUrl = findDocumentPath($row['file'], $row['doc_type'], $row['no_drf']);

                                echo '<tr>';
                                echo '<td>'. $i++ .'</td>';
                                echo '<td>'. htmlspecialchars($row['tgl_upload']) .'</td>';
                                echo '<td>'. htmlspecialchars($row['no_doc'])     .'</td>';
                                echo '<td>'. htmlspecialchars($row['no_rev'])     .'</td>';
                                echo '<td>'. htmlspecialchars($row['no_drf'])     .'</td>';
                                echo '<td><a href="'. htmlspecialchars($fileUrl) .'" target="_blank">'. htmlspecialchars($row['title']) .'</a></td>';
                                echo '<td>'. htmlspecialchars($row['status'])     .'</td>';
                                echo '<td>'. htmlspecialchars($row['doc_type'])   .'</td>';
                                echo '<td>'. htmlspecialchars($row['process'])    .'</td>';
                                echo '<td>'. htmlspecialchars($row['section'])    .'</td>';
                                echo '<td>'. htmlspecialchars($row['device'])     .'</td>';

                                // Detail Buttons
                                echo '<td style="white-space:nowrap;">';
                                echo '<a class="btn btn-xs btn-info" href="detail.php?drf='.urlencode($row['no_drf']).'&no_doc='.urlencode($row['no_doc']).'"><span class="glyphicon glyphicon-search"></span></a> ';
                                echo '<a class="btn btn-xs btn-info" href="radf.php?drf='.urlencode($row['no_drf']).'&section='.urlencode($row['section']).'"><span class="glyphicon glyphicon-eye-open"></span></a> ';
                                echo '<a class="btn btn-xs btn-info" href="lihat_approver.php?drf='.urlencode($row['no_drf']).'"><span class="glyphicon glyphicon-user"></span></a>';
                                echo '</td>';

                                // Admin Actions
                                if ($isAdmin) {
                                    echo '<td style="white-space:nowrap;">';
                                    echo '<a href="edit_doc.php?drf='.urlencode($row['no_drf']).'" class="btn btn-xs btn-primary"><span class="glyphicon glyphicon-pencil"></span></a> ';
                                    echo '<a href="del_doc.php?drf='.urlencode($row['no_drf']).'" class="btn btn-xs btn-danger" onClick="return confirm(\'Delete?\')"><span class="glyphicon glyphicon-remove"></span></a> ';

                                    $currStatus = trim(strtolower($row['status']));
                                    if ($currStatus === 'secured' || $currStatus === 'approved') {
                                        $btnClass = ($currStatus === 'approved') ? 'btn-warning' : 'btn-success';
                                        $btnTitle = ($currStatus === 'approved') ? 'Approve to Secure' : 'Secure Document';
                                        echo '<a data-toggle="modal" data-target="#myModal2"
                                                data-id="'.htmlspecialchars($row['no_drf']).'"
                                                data-nodoc="'.htmlspecialchars($row['no_doc']).'"
                                                data-lama="'.htmlspecialchars($row['file']).'"
                                                data-status="'.htmlspecialchars($row['status']).'"
                                                class="btn btn-xs '.$btnClass.' sec-file" title="'.$btnTitle.'">
                                                <span class="glyphicon glyphicon-lock"></span>
                                             </a> ';
                                    }
                                    echo '<a href="ganti_doc.php?drf='.urlencode($row['no_drf']).'&type='.urlencode($row['doc_type']).'" class="btn btn-xs btn-warning"><span class="glyphicon glyphicon-refresh"></span> Ganti</a>';
                                    echo '</td>';
                                }

                                // Evidence Column
                                if ($isLoggedIn) {
                                    echo '<td style="white-space:nowrap;">';
                                    $currentPageUrl  = $_SERVER['PHP_SELF'] . '?' . $_SERVER['QUERY_STRING'];
                                    $encodedReturnUrl = urlencode($currentPageUrl);

                                    if ($has_sos) {
                                        echo '<a href="lihat_evidence.php?drf='.urlencode($row['no_drf']).'&return_url='.$encodedReturnUrl.'" class="btn btn-xs btn-primary"><span class="glyphicon glyphicon-file"></span> Lihat</a>';
                                    } else {
                                        if ($isAdmin || $isOriginator) {
                                            echo '<button type="button" class="btn btn-xs btn-success btn-upload-sos"
                                                    data-drf="'.htmlspecialchars($row['no_drf']).'"
                                                    data-nodoc="'.htmlspecialchars($row['no_doc']).'"
                                                    data-return-url="'.htmlspecialchars($encodedReturnUrl).'">
                                                    <span class="glyphicon glyphicon-upload"></span> Upload
                                                  </button>';
                                        } else {
                                            echo '<span class="text-muted" style="font-size:11px;">Belum ada</span>';
                                        }
                                    }
                                    echo '</td>';
                                }
                                echo '</tr>';
                            }
                            ?>
                        </tbody>
                    </table>
                </div>

                <?php if (!$isAll && $totalRows > 0):
                    $totalPages = ceil($totalRows / $perPage);
                    if ($totalPages > 1): ?>
                    <nav>
                        <ul class="pagination justify-content-center">
                            <?php if ($page > 1): ?>
                                <li><a href="<?php echo build_page_url($page-1); ?>">Prev</a></li>
                            <?php endif; ?>
                            <?php
                            $range = 2;
                            for ($p = max(1, $page - $range); $p <= min($totalPages, $page + $range); $p++) {
                                $active = ($p == $page) ? ' class="active"' : '';
                                echo '<li'.$active.'><a href="'.build_page_url($p).'">'.$p.'</a></li>';
                            }
                            ?>
                            <?php if ($page < $totalPages): ?>
                                <li><a href="<?php echo build_page_url($page+1); ?>">Next</a></li>
                            <?php endif; ?>
                        </ul>
                    </nav>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>

    <?php else: ?>
        <div class="container">
            <div style="margin-bottom: 18px; padding: 0 15px;">
                <div class="alert alert-warning">Tidak ada hasil untuk filter tersebut.</div>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php if ($isAdmin): ?>
<div class="modal fade" id="myModal2" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal">&times;</button>
                <h4 class="modal-title" id="modal_title_text">Update Document Status</h4>
            </div>
            <div class="modal-body">
                <form name="secure_doc" method="POST" action="process.php" enctype="multipart/form-data">
                    <input type="hidden" name="drf"   id="drf">
                    <input type="hidden" name="lama"  id="lama">
                    <input type="hidden" name="status" id="status">
                    <input type="hidden" name="nodoc" id="nodoc">

                    <div class="alert alert-info">
                        <strong>No:</strong>     <span id="current_doc_no"></span><br>
                        <strong>File:</strong>   <span id="current_doc_name"></span><br>
                        <strong>Status:</strong> <span id="current_status_display"></span>
                    </div>

                    <div id="status_warning_approved" class="alert alert-warning" style="display:none;">
                        <strong>Action:</strong> Change <strong>"Approved"</strong> to <strong>"Secured"</strong>
                    </div>
                    <div id="status_warning_secured" class="alert alert-danger" style="display:none;">
                        <strong>Action:</strong> Change <strong>"Secured"</strong> to <strong>"Obsolete"</strong>
                    </div>

                    <div class="form-group">
                        <label>Upload New File (Optional):</label>
                        <input type="file" name="baru" class="form-control">
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                        <input type="submit" name="upload" value="Update Status" class="btn btn-primary"
                               id="btn_submit_modal" onclick="return confirmUpdate();">
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($isAdmin || $isOriginator): ?>
<div class="modal fade" id="modalSosialisasi" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="upload_evidence.php" enctype="multipart/form-data">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                    <h4 class="modal-title">Upload Evidence</h4>
                </div>
                <div class="modal-body">
                    <p>Doc: <strong id="modal_upload_nodoc"></strong></p>
                    <input type="hidden" name="drf" id="modal_upload_drf">
                    <div class="form-group">
                        <label>File (pdf/jpg/png)</label>
                        <input type="file" name="sos_file" class="form-control"
                               accept=".pdf,.jpg,.jpeg,.png" required>
                    </div>
                    <div class="form-group">
                        <label>Catatan</label>
                        <textarea name="notes" class="form-control" rows="3"></textarea>
                    </div>
                    <?php if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); ?>
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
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

<script>
function confirmUpdate() {
    const status = document.querySelector('#myModal2 #status').value.trim().toLowerCase();
    let msg = 'Are you sure you want to update this document?';
    if (status === 'approved') msg = 'Secure this document? (Approved -> Secured)';
    else if (status === 'secured') msg = 'Mark as Obsolete? (Secured -> Obsolete)';
    return confirm(msg);
}

(function(){
    const form         = document.getElementById('searchForm');
    const perPageInput = document.getElementById('perPageInput');

    // Per Page Buttons
    document.querySelectorAll('.btn-group button[data-per]').forEach(function(b){
        b.addEventListener('click', function(){
            const per = this.getAttribute('data-per');
            if (per === 'all' && !confirm('Show all results? This may take time.')) return;
            if (perPageInput) { perPageInput.value = per; }
            form.submit();
        });
    });

    // Modal Logic via Event Delegation
    document.addEventListener('click', function(e){

        // Secure Modal
        if (e.target.closest('.sec-file')) {
            const el = e.target.closest('.sec-file');
            document.querySelector('#myModal2 #drf').value    = el.getAttribute('data-id');
            document.querySelector('#myModal2 #lama').value   = el.getAttribute('data-lama');
            document.querySelector('#myModal2 #status').value = el.getAttribute('data-status');
            document.querySelector('#myModal2 #nodoc').value  = el.getAttribute('data-nodoc');
            document.querySelector('#myModal2 #current_doc_no').textContent      = el.getAttribute('data-nodoc');
            document.querySelector('#myModal2 #current_doc_name').textContent    = el.getAttribute('data-lama');
            document.querySelector('#myModal2 #current_status_display').textContent = el.getAttribute('data-status');

            const status  = el.getAttribute('data-status').trim().toLowerCase();
            const btn     = document.querySelector('#btn_submit_modal');
            const warnApp = document.querySelector('#status_warning_approved');
            const warnSec = document.querySelector('#status_warning_secured');

            if (warnApp) warnApp.style.display = 'none';
            if (warnSec) warnSec.style.display = 'none';

            if (status === 'approved') {
                if (warnApp) warnApp.style.display = 'block';
                if (btn) { btn.className = 'btn btn-success'; btn.value = 'Secure Document'; }
            } else if (status === 'secured') {
                if (warnSec) warnSec.style.display = 'block';
                if (btn) { btn.className = 'btn btn-danger'; btn.value = 'Mark as Obsolete'; }
            } else {
                if (btn) { btn.className = 'btn btn-primary'; btn.value = 'Update Status'; }
            }
        }

        // Evidence Upload Modal
        if (e.target.closest('.btn-upload-sos')) {
            const btn = e.target.closest('.btn-upload-sos');
            document.getElementById('modal_upload_drf').value       = btn.getAttribute('data-drf');
            document.getElementById('modal_upload_nodoc').textContent = btn.getAttribute('data-nodoc');

            const uploadForm = document.querySelector('#modalSosialisasi form');
            const retUrl     = btn.getAttribute('data-return-url');
            let   input      = uploadForm.querySelector('input[name="return_url"]');
            if (!input) {
                input      = document.createElement('input');
                input.type = 'hidden';
                input.name = 'return_url';
                uploadForm.appendChild(input);
            }
            input.value = decodeURIComponent(retUrl);

            $('#modalSosialisasi').modal('show');
        }
    });
})();
</script>

</body>
</html>
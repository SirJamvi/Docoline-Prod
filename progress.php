<?php
include('header.php');
include('koneksi.php');

// ✅ SECURITY CHECK: Hanya Approver yang boleh akses
if (!isset($_SESSION['state']) || $_SESSION['state'] !== 'Approver') {
    echo "<script>alert('Access denied! Only Approvers can access this page.'); window.location='index_login.php';</script>";
    exit;
}

// ✅ GET NRP from session (use 'username' not 'nrp')
$nrp = isset($_SESSION['username']) ? $_SESSION['username'] : '';

// ✅ GET APPROVER INFO (Section & Name)
$sql_approver = "SELECT section, name, email FROM users WHERE username='$nrp' LIMIT 1";
$result_approver = mysqli_query($link, $sql_approver);

// ✅ SAFE CHECK: Pastikan data approver ada
if ($result_approver && mysqli_num_rows($result_approver) > 0) {
    $approver_data = mysqli_fetch_assoc($result_approver);
    $approver_section = isset($approver_data['section']) ? trim($approver_data['section']) : '';
    $approver_name = isset($approver_data['name']) ? trim($approver_data['name']) : '';
} else {
    $approver_section = '';
    $approver_name = 'Unknown';
    error_log("Approver data not found for NRP: " . $nrp);
}

// ✅ NORMALIZE SECTION (remove "Section" suffix)
function normalizeSection($section) {
    if (empty($section)) return $section;
    $section = trim($section);
    $section = preg_replace('/\s+Section$/i', '', $section);
    return $section;
}

$approver_section_normalized = normalizeSection($approver_section);

// ✅ BUILD SECTION VARIANTS - Support all sections with variations
$section_variants = array($approver_section_normalized);

// Add common section variations (with/without "Section" suffix)
if (!empty($approver_section_normalized)) {
    $section_variants[] = $approver_section_normalized . ' Section';
}

// SPECIAL CASES for specific sections based on actual database
switch (strtolower($approver_section_normalized)) {
    case 'qa':
        $section_variants[] = 'QC';
        $section_variants[] = 'QA Section';
        $section_variants[] = 'Quality Assurance';
        break;
    
    case 'qc':
        $section_variants[] = 'QA';
        $section_variants[] = 'QA Section';
        $section_variants[] = 'Quality Control';
        break;
    
    case 'production':
        $section_variants[] = 'Production Section';
        break;
    
    case 'engineering':
        $section_variants[] = 'Engineering Section';
        break;
    
    case 'purchasing and mc':
        $section_variants[] = 'Purchasing and MC Section';
        break;
    
    case 'ga and personnel':
        $section_variants[] = 'GA and Personnel Section';
        break;
    
    case 'management information system':
        $section_variants[] = 'MIS';
        break;
    
    case 'product warehouse control':
        $section_variants[] = 'PWC';
        $section_variants[] = 'Warehouse';
        break;
    
    case 'product innovation':
        $section_variants[] = 'Innovation';
        break;
    
    case 'research and development':
        $section_variants[] = 'RND';
        $section_variants[] = 'R&D';
        break;
    
    case 'business management':
        $section_variants[] = 'Business Mgmt';
        break;
    
    case 'exim control':
        $section_variants[] = 'EXIM';
        break;
    
    case 'production sales control':
        $section_variants[] = 'Production Sales Control Section';
        $section_variants[] = 'PSC';
        break;
    
    case 'maintenance':
        $section_variants[] = 'Maintenance Section';
        $section_variants[] = 'MT';
        break;
    
    case 'accounting':
        $section_variants[] = 'Accounting Section';
        $section_variants[] = 'Finance';
        break;
    
    case 'fcs group':
    case 'fcs':
        $section_variants[] = 'FCS Group';
        $section_variants[] = 'FCS Section';
        break;
    
    case 'job innovation':
        $section_variants[] = 'Job Innovation Section';
        break;
}

// Remove duplicates and empty values
$section_variants = array_unique(array_filter($section_variants));

// Build section condition for SQL
$section_condition = "(";
foreach ($section_variants as $i => $variant) {
    if ($i > 0) $section_condition .= " OR ";
    $section_condition .= "LOWER(TRIM(users.section)) = LOWER('" . mysqli_real_escape_string($link, $variant) . "')";
}
$section_condition .= ")";

// ✅ VALIDATE: Pastikan section tidak kosong
if (empty($approver_section_normalized)) {
    echo "<div class='container-fluid' style='margin-top:100px;'>";
    echo "<div class='alert alert-danger'>";
    echo "<h4><span class='glyphicon glyphicon-exclamation-sign'></span> Error: No Section Data</h4>";
    echo "<p>Your account doesn't have a section assigned. Please contact administrator.</p>";
    echo "<p><a href='index_login.php' class='btn btn-default'>Back to Home</a></p>";
    echo "</div>";
    echo "</div>";
    include('footer.php');
    exit;
}

// ✅ GET LIST BAWAHAN
$sql_bawahan = "SELECT 
                    username,
                    name,
                    email,
                    state,
                    section
                FROM users
                WHERE $section_condition
                AND (LOWER(state) = 'admin' OR LOWER(state) = 'originator')
                ORDER BY state, name";

$result_bawahan = mysqli_query($link, $sql_bawahan);

if (!$result_bawahan) {
    die("Query Error: " . mysqli_error($link));
}

// ✅ Hitung statistik dokumen untuk setiap bawahan
function getDocumentStats($link, $user_id) {
    $sql_stats = "SELECT 
                    COUNT(*) as total,
                    SUM(CASE WHEN status = 'Review' OR status = 'Pending' THEN 1 ELSE 0 END) as review,
                    SUM(CASE WHEN status = 'Secured' THEN 1 ELSE 0 END) as secured,
                    SUM(CASE WHEN status = 'Obsolete' OR status = 'Obsolate' THEN 1 ELSE 0 END) as obsolete
                  FROM docu
                  WHERE user_id = '$user_id'";
    
    $result_stats = mysqli_query($link, $sql_stats);
    return mysqli_fetch_assoc($result_stats);
}

// ✅ GET OVERALL SECTION STATISTICS
$sql_section_stats = "SELECT 
                        COUNT(*) as total,
                        SUM(CASE WHEN docu.status = 'Review' OR docu.status = 'Pending' THEN 1 ELSE 0 END) as review,
                        SUM(CASE WHEN docu.status = 'Secured' THEN 1 ELSE 0 END) as secured,
                        SUM(CASE WHEN docu.status = 'Obsolete' OR docu.status = 'Obsolate' THEN 1 ELSE 0 END) as obsolete
                      FROM docu
                      INNER JOIN users ON docu.user_id = users.username
                      WHERE $section_condition
                      AND (LOWER(users.state) = 'admin' OR LOWER(users.state) = 'originator')";

$result_section_stats = mysqli_query($link, $sql_section_stats);
$section_stats = mysqli_fetch_assoc($result_section_stats);

// ✅ ✅ ✅ HITUNG PERSENTASE - CRITICAL FIX
$total_docs = $section_stats['total'];

if ($total_docs > 0) {
    $review_pct = ($section_stats['review'] / $total_docs) * 100;
    $secured_pct = ($section_stats['secured'] / $total_docs) * 100;
    $obsolete_pct = ($section_stats['obsolete'] / $total_docs) * 100;
    $secured_rate = round($secured_pct, 1);
} else {
    $review_pct = 0;
    $secured_pct = 0;
    $obsolete_pct = 0;
    $secured_rate = 0;
}

// ✅ Prepare data for charts
$team_members_data = array();
$result_bawahan_data = mysqli_query($link, $sql_bawahan); // Re-query for data
while ($member = mysqli_fetch_assoc($result_bawahan_data)) {
    $stats = getDocumentStats($link, $member['username']);
    $team_members_data[] = array(
        'name' => $member['name'],
        'username' => $member['username'],
        'state' => $member['state'],
        'stats' => $stats
    );
}
?>

<style>
/* ===== SOFT COLOR PALETTE ===== */
:root {
    --soft-blue: #6B9BD1;
    --soft-purple: #9B8FC4;
    --soft-green: #7EC8A3;
    --soft-orange: #F4A261;
    --soft-red: #E76F51;
    --soft-gray: #95A5A6;
    --light-bg: #F8F9FB;
    --card-bg: #FFFFFF;
    --text-primary: #2C3E50;
    --text-secondary: #7F8C8D;
}

/* ===== RESET & BASE ===== */
* {
    box-sizing: border-box;
}

html {
    scroll-behavior: smooth;
}

/* ===== CHART CONTAINER ===== */
.chart-container {
    background: var(--card-bg);
    border-radius: 16px;
    padding: 28px;
    margin-bottom: 28px;
    box-shadow: 0 4px 16px rgba(0,0,0,0.08);
    border: 1px solid rgba(0,0,0,0.04);
    position: relative;
    overflow: hidden;
}

.chart-container::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 4px;
    background: linear-gradient(90deg, var(--soft-blue), var(--soft-purple));
}

.chart-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 24px;
}

.chart-title {
    font-size: 18px;
    font-weight: 600;
    color: var(--text-primary);
    margin: 0;
}

.chart-title i {
    color: var(--soft-blue);
    margin-right: 8px;
}

/* ===== PURE CSS PIE CHART ===== */
.css-pie-chart {
    width: 220px;
    height: 220px;
    border-radius: 50%;
    margin: 0 auto 20px;
    background: conic-gradient(
        var(--soft-orange) 0deg,
        var(--soft-orange) <?php echo $review_pct * 3.6; ?>deg,
        var(--soft-green) <?php echo $review_pct * 3.6; ?>deg,
        var(--soft-green) <?php echo ($review_pct + $secured_pct) * 3.6; ?>deg,
        var(--soft-gray) <?php echo ($review_pct + $secured_pct) * 3.6; ?>deg,
        var(--soft-gray) 360deg
    );
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
    position: relative;
}

.css-pie-chart::after {
    content: '';
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    width: 40px;
    height: 40px;
    background: white;
    border-radius: 50%;
    z-index: 2;
}

.css-pie-legend {
    display: flex;
    flex-direction: column;
    gap: 12px;
    max-width: 300px;
    margin: 0 auto;
}

.css-legend-item {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 14px;
}

.css-legend-color {
    width: 20px;
    height: 20px;
    border-radius: 4px;
    flex-shrink: 0;
}

.color-review { background: var(--soft-orange); }
.color-secured { background: var(--soft-green); }
.color-obsolete { background: var(--soft-gray); }

/* ===== PURE CSS DOUGHNUT CHART ===== */
.css-donut-chart {
    position: relative;
    width: 220px;
    height: 220px;
    margin: 0 auto;
}

.css-donut {
    width: 100%;
    height: 100%;
    border-radius: 50%;
    background: conic-gradient(
        var(--soft-green) 0deg,
        var(--soft-green) <?php echo $secured_pct * 3.6; ?>deg,
        #E8F5E9 <?php echo $secured_pct * 3.6; ?>deg,
        #E8F5E9 360deg
    );
    position: relative;
}

.css-donut::before {
    content: '';
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    width: 65%;
    height: 65%;
    background: white;
    border-radius: 50%;
    z-index: 1;
}

.css-donut-center {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    text-align: center;
    z-index: 10;
}

.css-donut-percentage {
    font-size: 42px;
    font-weight: 700;
    color: var(--soft-green);
    line-height: 1;
}

.css-donut-label {
    font-size: 13px;
    color: var(--text-secondary);
    margin-top: 4px;
    font-weight: 600;
}

/* ===== FIX UNTUK TEAM MEMBER CARDS ===== */

/* Reset row untuk memastikan alignment */
.row {
    display: flex;
    flex-wrap: wrap;
    margin-right: -15px;
    margin-left: -15px;
}

/* Pastikan semua kolom memiliki tinggi yang sama */
.row > [class*='col-'] {
    display: flex;
    flex-direction: column;
}

/* ===== PERSON CARDS - FIXED ALIGNMENT ===== */
.person-card {
    background: var(--card-bg);
    border-radius: 12px;
    padding: 24px;
    margin-bottom: 24px;
    box-shadow: 0 2px 12px rgba(0,0,0,0.06);
    transition: all 0.3s ease;
    border: 1px solid rgba(0,0,0,0.04);
    cursor: pointer;
    position: relative;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    height: 100%; /* CRITICAL FIX - Membuat semua card sama tinggi */
}

.person-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    width: 4px;
    height: 100%;
    background: var(--soft-blue);
    transition: width 0.3s ease;
}

.person-card.admin::before { background: var(--soft-red); }
.person-card.originator::before { background: var(--soft-green); }

.person-card:hover {
    box-shadow: 0 8px 24px rgba(0,0,0,0.1);
    transform: translateY(-4px);
}

.person-card:hover::before {
    width: 6px;
}

.person-header {
    display: flex;
    align-items: center;
    margin-bottom: 20px;
}

.person-avatar {
    width: 64px;
    height: 64px;
    border-radius: 16px;
    background: linear-gradient(135deg, var(--soft-blue) 0%, var(--soft-purple) 100%);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 24px;
    font-weight: 600;
    margin-right: 16px;
    box-shadow: 0 4px 12px rgba(107, 155, 209, 0.3);
    flex-shrink: 0;
}

.person-card.admin .person-avatar {
    background: linear-gradient(135deg, var(--soft-red) 0%, #E89E88 100%);
}

.person-card.originator .person-avatar {
    background: linear-gradient(135deg, var(--soft-green) 0%, #A8DBC0 100%);
}

.person-info {
    flex: 1;
    min-width: 0;
}

.person-info h4 {
    margin: 0 0 6px 0;
    color: var(--text-primary);
    font-size: 18px;
    font-weight: 600;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.person-info .role-badge {
    display: inline-block;
    padding: 4px 12px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 600;
    color: white;
    text-transform: uppercase;
}

.role-badge.admin { background: var(--soft-red); }
.role-badge.originator { background: var(--soft-green); }

.person-info .email-text {
    font-size: 13px;
    color: var(--text-secondary);
    margin-top: 4px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.person-stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 12px;
    margin-top: 20px;
    margin-bottom: 20px;
    flex-grow: 0; /* Tidak membiarkan stats mengambil space lebih */
}

.stat-item {
    text-align: center;
    padding: 14px 8px;
    background: var(--light-bg);
    border-radius: 10px;
    transition: all 0.3s ease;
}

.stat-item:hover {
    background: #EEF1F5;
    transform: scale(1.05);
}

.stat-item .number {
    font-size: 26px;
    font-weight: 700;
    display: block;
    line-height: 1;
    margin-bottom: 4px;
}

.stat-item .label {
    font-size: 11px;
    color: var(--text-secondary);
    text-transform: uppercase;
}

.stat-item.total .number { color: var(--soft-blue); }
.stat-item.review .number { color: var(--soft-orange); }
.stat-item.approved .number { color: var(--soft-green); }
.stat-item.pending .number { color: var(--soft-red); }

.view-details-btn {
    margin-top: auto; /* CRITICAL FIX - Push button ke bawah */
    width: 100%;
    background: white;
    color: var(--soft-blue);
    border: none;
    padding: 12px;
    border-radius: 10px;
    font-weight: 600;
    transition: all 0.3s ease;
}

.view-details-btn:hover {
    background: #f8f9fa;
    transform: translateY(-2px);
    color: var(--soft-blue);
}

.view-details-btn:active {
    transform: translateY(0);
}

/* ===== HAPUS ANIMASI DELAY YANG BIKIN BERANTAKAN ===== */
.person-card {
    animation: fadeInUp 0.5s ease-out; /* Semua card muncul bersamaan */
}

/* Hapus delay per-child */
.person-card:nth-child(1),
.person-card:nth-child(2),
.person-card:nth-child(3),
.person-card:nth-child(4),
.person-card:nth-child(5),
.person-card:nth-child(6) {
    animation-delay: 0s; /* Set semua jadi 0 */
}

@keyframes fadeInUp {
    from {
        opacity: 0;
        transform: translateY(20px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

/* ===== RESPONSIVE ===== */
@media (max-width: 768px) {
    .person-stats {
        grid-template-columns: repeat(2, 1fr);
    }
    
    .person-avatar {
        width: 56px;
        height: 56px;
        font-size: 20px;
    }
    
    .person-info h4 {
        font-size: 16px;
    }
}

/* ===== SECTION OVERVIEW - NEW DESIGN ===== */
.section-overview {
    background: linear-gradient(135deg, #5B9FD8 0%, #4A7BA7 100%);
    color: white;
    padding: 40px 50px;
    border-radius: 16px;
    margin-bottom: 32px;
    box-shadow: 0 8px 24px rgba(74, 123, 167, 0.35);
    position: relative;
    overflow: hidden;
}

/* Decorative background effect */
.section-overview::before {
    content: '';
    position: absolute;
    top: -30%;
    right: -15%;
    width: 500px;
    height: 500px;
    background: radial-gradient(circle, rgba(255,255,255,0.08) 0%, transparent 70%);
    border-radius: 50%;
}

.section-overview::after {
    content: '';
    position: absolute;
    bottom: -40%;
    left: -10%;
    width: 400px;
    height: 400px;
    background: radial-gradient(circle, rgba(255,255,255,0.05) 0%, transparent 70%);
    border-radius: 50%;
}

/* Title styling */
.section-overview h2 {
    margin: 0 0 8px 0;
    font-size: 32px;
    font-weight: 700;
    position: relative;
    z-index: 1;
    display: flex;
    align-items: center;
    gap: 12px;
}

.section-overview h2 .glyphicon {
    font-size: 28px;
}

/* Subtitle/Approver info */
.section-overview p {
    margin: 0 0 30px 0;
    font-size: 16px;
    opacity: 0.95;
    position: relative;
    z-index: 1;
    display: flex;
    align-items: center;
    gap: 8px;
}

.section-overview p .glyphicon {
    font-size: 14px;
}

/* Stats grid - 4 columns */
.overview-stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 20px;
    margin-top: 30px;
    position: relative;
    z-index: 1;
}

/* Individual stat card */
.overview-stat {
    text-align: center;
    padding: 28px 20px;
    background: rgba(255, 255, 255, 0.2);
    border-radius: 16px;
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.3);
    transition: all 0.3s ease;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
}

.overview-stat:hover {
    background: rgba(255, 255, 255, 0.28);
    transform: translateY(-4px);
    box-shadow: 0 6px 16px rgba(0, 0, 0, 0.15);
}

/* Number styling */
.overview-stat .number {
    font-size: 48px;
    font-weight: 700;
    display: block;
    margin-bottom: 8px;
    line-height: 1;
    text-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
}

/* Label styling */
.overview-stat .label {
    font-size: 14px;
    opacity: 0.95;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

/* Responsive adjustments */
@media (max-width: 1200px) {
    .section-overview {
        padding: 35px 40px;
    }
    
    .section-overview h2 {
        font-size: 28px;
    }
    
    .overview-stat .number {
        font-size: 42px;
    }
}

@media (max-width: 992px) {
    .section-overview {
        padding: 30px 35px;
    }
    
    .section-overview h2 {
        font-size: 24px;
    }
    
    .overview-stats {
        grid-template-columns: repeat(2, 1fr);
        gap: 16px;
    }
    
    .overview-stat {
        padding: 24px 16px;
    }
    
    .overview-stat .number {
        font-size: 36px;
    }
}

@media (max-width: 768px) {
    .section-overview {
        padding: 25px 20px;
    }
    
    .section-overview h2 {
        font-size: 20px;
        flex-direction: column;
        align-items: flex-start;
        gap: 8px;
    }
    
    .section-overview p {
        font-size: 14px;
        flex-direction: column;
        align-items: flex-start;
        gap: 4px;
    }
    
    .overview-stats {
        gap: 12px;
    }
    
    .overview-stat {
        padding: 20px 12px;
    }
    
    .overview-stat .number {
        font-size: 32px;
    }
    
    .overview-stat .label {
        font-size: 12px;
    }
}

@media (max-width: 576px) {
    .section-overview {
        padding: 20px 16px;
    }
    
    .section-overview h2 {
        font-size: 18px;
    }
    
    .section-overview h2 .glyphicon {
        font-size: 20px;
    }
    
    .overview-stat .number {
        font-size: 28px;
    }
    
    .overview-stat .label {
        font-size: 11px;
    }
}
</style>

<br><br><br>
<div class="container-fluid">
    
    <!-- SECTION OVERVIEW -->
    <div class="section-overview">
        <h2>
            <span class="glyphicon glyphicon-signal"></span> 
            Progress Monitoring - <?php echo htmlspecialchars($approver_section); ?>
        </h2>
        <p>
            <span class="glyphicon glyphicon-user"></span> 
            Approver: <strong><?php echo htmlspecialchars($approver_name); ?></strong> (<?php echo htmlspecialchars($nrp); ?>)
        </p>
        
        <div class="overview-stats">
            <div class="overview-stat">
                <span class="number"><?php echo $section_stats['total']; ?></span>
                <span class="label">Total Documents</span>
            </div>
            <div class="overview-stat">
                <span class="number"><?php echo $section_stats['review']; ?></span>
                <span class="label">In Review</span>
            </div>
            <div class="overview-stat">
                <span class="number"><?php echo $section_stats['secured']; ?></span>
                <span class="label">Secured</span>
            </div>
            <div class="overview-stat">
                <span class="number"><?php echo $section_stats['obsolete']; ?></span>
                <span class="label">Obsolete</span>
            </div>
        </div>
    </div>

    <!-- CHARTS SECTION -->
    <div class="row">
        <!-- Pie Chart -->
        <div class="col-md-6">
            <div class="chart-container">
                <div class="chart-header">
                    <h3 class="chart-title">
                        <i class="glyphicon glyphicon-stats"></i>
                        Document Status Distribution
                    </h3>
                </div>
                <div class="css-pie-chart"></div>
                <div class="css-pie-legend">
                    <div class="css-legend-item">
                        <div class="css-legend-color color-review"></div>
                        <span>In Review: <?php echo $section_stats['review']; ?> (<?php echo number_format($review_pct, 1); ?>%)</span>
                    </div>
                    <div class="css-legend-item">
                        <div class="css-legend-color color-secured"></div>
                        <span>Secured: <?php echo $section_stats['secured']; ?> (<?php echo number_format($secured_pct, 1); ?>%)</span>
                    </div>
                    <div class="css-legend-item">
                        <div class="css-legend-color color-obsolete"></div>
                        <span>Obsolete: <?php echo $section_stats['obsolete']; ?> (<?php echo number_format($obsolete_pct, 1); ?>%)</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Doughnut Chart -->
        <div class="col-md-6">
            <div class="chart-container">
                <div class="chart-header">
                    <h3 class="chart-title">
                        <i class="glyphicon glyphicon-dashboard"></i>
                        Secured Document Rate
                    </h3>
                </div>
                <div class="css-donut-chart">
                    <div class="css-donut">
                        <div class="css-donut-center">
                            <div class="css-donut-percentage"><?php echo $secured_rate; ?>%</div>
                            <div class="css-donut-label">Secured Rate</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- LIST BAWAHAN HEADER -->
    <div class="row">
        <div class="col-md-12">
            <h3 class="page-title">
                <span class="glyphicon glyphicon-list"></span> 
                Team Members 
                <span class="badge" style="background: var(--soft-blue); color: white; font-size: 14px; padding: 6px 12px; border-radius: 12px;">
                    <?php echo count($team_members_data); ?>
                </span>
            </h3>
            <p class="page-subtitle">Click on a team member to view their document progress</p>
            <hr class="section-divider">
        </div>
    </div>

    <!-- LIST BAWAHAN CARDS -->
    <div class="row">
        <?php if (count($team_members_data) == 0): ?>
            <div class="col-md-12">
                <div class="no-data">
                    <h4>No Team Members Found</h4>
                    <p>There are no Admin or Originator in <strong><?php echo htmlspecialchars($approver_section); ?></strong> section.</p>
                </div>
            </div>
        <?php else: ?>
            <?php foreach ($team_members_data as $bawahan): 
                $stats = $bawahan['stats'];
                $role_class = strtolower($bawahan['state']);
                $initials = strtoupper(substr($bawahan['name'], 0, 2));
            ?>
            <div class="col-md-6 col-lg-4">
                <div class="person-card <?php echo $role_class; ?>" 
                     onclick="window.location.href='progress_detail.php?user_id=<?php echo urlencode($bawahan['username']); ?>'">
                    
                    <div class="person-header">
                        <div class="person-avatar">
                            <?php echo $initials; ?>
                        </div>
                        <div class="person-info">
                            <h4><?php echo htmlspecialchars($bawahan['name']); ?></h4>
                            <span class="role-badge <?php echo $role_class; ?>">
                                <?php echo htmlspecialchars($bawahan['state']); ?>
                            </span>
                            <div class="email-text">
                                <span class="glyphicon glyphicon-envelope"></span> 
                                <?php echo htmlspecialchars($bawahan['username']); ?>
                            </div>
                        </div>
                    </div>

                    <div class="person-stats">
                        <div class="stat-item total">
                            <span class="number"><?php echo $stats['total']; ?></span>
                            <span class="label">Total</span>
                        </div>
                        <div class="stat-item review">
                            <span class="number"><?php echo $stats['review']; ?></span>
                            <span class="label">Review</span>
                        </div>
                        <div class="stat-item approved">
                            <span class="number"><?php echo $stats['secured']; ?></span>
                            <span class="label">Secured</span>
                        </div>
                        <div class="stat-item pending">
                            <span class="number"><?php echo $stats['obsolete']; ?></span>
                            <span class="label">Obsolete</span>
                        </div>
                    </div>

                    <button class="btn view-details-btn" type="button">
                        <span class="glyphicon glyphicon-eye-open"></span> View Documents
                    </button>
                </div>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

</div>

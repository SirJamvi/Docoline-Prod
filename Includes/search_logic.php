<?php
/**
 * ================================================================
 * FILE: includes/search_logic.php
 * UPDATED: Fixed duplicate results bug
 * - Renamed 'drf' GET param to 'search_drf' to avoid conflict with navigation URLs
 * - Renamed 'section' GET param to 'search_section' to avoid conflict
 * - Added SELECT DISTINCT as safety net
 * ================================================================
 */

// 1. AUTHENTICATION
if (session_status() === PHP_SESSION_NONE) { session_start(); }
$isLoggedIn   = isset($_SESSION['username']) && !empty($_SESSION['username']);
$isAdmin      = $isLoggedIn && (isset($_SESSION['state']) && $_SESSION['state'] === 'Admin');
$isOriginator = $isLoggedIn && (isset($_SESSION['state']) && $_SESSION['state'] === 'Originator');
$state        = $isLoggedIn && isset($_SESSION['state'])   ? $_SESSION['state']   : '';
$user_id      = $isLoggedIn && isset($_SESSION['user_id']) ? $_SESSION['user_id'] : '';

// 2. DATABASE & FUNCTIONS
include 'koneksi.php';
require_once('Connections/config.php');
require_once __DIR__ . '/doc_functions.php';

// 3. GET DOCUMENT TYPES
$types  = [];
$qtypes = "SELECT DISTINCT doc_type FROM docu WHERE doc_type IS NOT NULL AND doc_type <> '' ORDER BY doc_type";
$rtypes = mysqli_query($link, $qtypes);
if ($rtypes) {
    while ($t = mysqli_fetch_assoc($rtypes)) { $types[] = $t['doc_type']; }
    mysqli_free_result($rtypes);
}

// 3.5. GET SECTIONS LIST (For dropdown in search.php)
$sectionsList = [];
$qSec = "SELECT id_section, sect_name FROM section ORDER BY id_section ASC";
$rSec = mysqli_query($link, $qSec);
if ($rSec) {
    while ($s = mysqli_fetch_assoc($rSec)) { $sectionsList[] = $s; }
    mysqli_free_result($rSec);
}

// 4. SORTING DEFAULTS
$sortableColumns  = getSortableColumns();
$currentSortBy    = isset($_GET['sortby']) && array_key_exists($_GET['sortby'], $sortableColumns)
                        ? trim($_GET['sortby']) : 'no_drf';
$currentSortOrder = isset($_GET['sortorder']) && in_array(strtoupper(trim($_GET['sortorder'])), ['ASC','DESC'])
                        ? strtoupper(trim($_GET['sortorder'])) : 'DESC';
$currentPerPage   = $_GET['perPage'] ?? '20';
$currentSort      = $_GET['sort']    ?? 'oldest';

// ============================================
// 5. SEARCH PROCESSING
// ============================================

$searchResults = null;
$totalRows     = 0;
$startRow      = 0;
$endRow        = 0;

// Initialize filter variables from GET
$doc_no_raw    = isset($_GET['doc_no'])   ? trim($_GET['doc_no'])   : '';
$title         = isset($_GET['title'])    ? mysqli_real_escape_string($link, trim($_GET['title']))    : '';
$empid         = isset($_GET['empid'])    ? mysqli_real_escape_string($link, trim($_GET['empid']))    : '';
$doc_type      = isset($_GET['doc_type']) ? mysqli_real_escape_string($link, trim($_GET['doc_type'])) : '';

// FIX: Renamed from 'section' → 'search_section' to avoid conflict with navigation URL params
$section_search = isset($_GET['search_section'])
                    ? mysqli_real_escape_string($link, trim($_GET['search_section'])) : '';

$bulan         = isset($_GET['bulan'])  ? mysqli_real_escape_string($link, trim($_GET['bulan']))  : '00';
$tahun         = isset($_GET['tahun'])  ? mysqli_real_escape_string($link, trim($_GET['tahun']))  : '00';
$status_filter = isset($_GET['status']) ? mysqli_real_escape_string($link, trim($_GET['status'])) : '';

// FIX: Renamed from 'drf' → 'search_drf' to avoid conflict with navigation URL params
// Previously: isset($_GET['drf']) would trigger $shouldSearch = true when clicking
// detail buttons like radf.php?drf=17265, causing unintended duplicate queries
$drf_search = isset($_GET['search_drf'])
                ? mysqli_real_escape_string($link, trim($_GET['search_drf'])) : '';

$perPageRaw = $currentPerPage;

// FIX: Removed 'drf' and 'section' from $shouldSearch triggers.
// These were causing the search to re-execute automatically when navigation
// URLs (e.g., back from radf.php?drf=17265) contained those parameters,
// resulting in visually duplicated rows.
$shouldSearch = isset($_GET['submit'])
    || isset($_GET['perPage'])
    || isset($_GET['page'])
    || isset($_GET['sort'])
    || isset($_GET['search_drf'])      // FIX: was 'drf'
    || isset($_GET['search_section']); // FIX: was 'section'

if ($shouldSearch) {

    // ===== BUILD WHERE CLAUSE =====
    $whereParts = [];

    // Fuzzy Search on Document Number
    if ($doc_no_raw !== '') {
        $fuzzyWhere = buildFuzzyWhereClause('no_doc', $doc_no_raw, $link);
        if (!empty($fuzzyWhere)) { $whereParts[] = $fuzzyWhere; }
    }

    if ($title !== '')   { $whereParts[] = "(title LIKE '%$title%')"; }
    if ($empid !== '')   { $whereParts[] = "(user_id = '$empid')"; }
    if ($doc_type !== '') { $whereParts[] = "(doc_type = '$doc_type')"; }

    // Section filter
    if ($section_search !== '') {
        $whereParts[] = "(docu.section = '$section_search')";
    }

    // Status filter
    if ($status_filter !== '') {
        if ($status_filter === 'Approve') {
            $whereParts[] = "(TRIM(LOWER(status)) = 'secured' OR TRIM(LOWER(status)) = 'approved')";
        } elseif ($status_filter === 'Obsolete') {
            $whereParts[] = "(TRIM(LOWER(status)) = 'obsolete')";
        } else {
            $whereParts[] = "(TRIM(LOWER(status)) = LOWER('$status_filter'))";
        }
    }

    // FIX: DRF search now uses 'search_drf' parameter (exact match preferred over LIKE
    // to avoid matching partial numbers, e.g. '172' matching '17265')
    if ($drf_search !== '') {
        $whereParts[] = "(no_drf = '$drf_search')"; // Changed LIKE '%x%' to exact match
    }

    // Date filter
    if ($bulan !== '00' && $tahun !== '00') {
        $whereParts[] = "(MID(tgl_upload,4,2) = '$bulan' AND RIGHT(tgl_upload,4) = '$tahun')";
    }

    $where = (count($whereParts) > 0) ? ' WHERE ' . implode(' AND ', $whereParts) : '';

    // ===== PAGINATION =====
    $isAll   = ($perPageRaw === 'all');
    $perPage = $isAll ? 0 : (int)$perPageRaw;
    if (!$isAll && $perPage <= 0) $perPage = 20;

    $page   = max(1, (int)($_GET['page'] ?? 1));
    $offset = ($page - 1) * $perPage;

    // ===== COUNT TOTAL ROWS =====
    // FIX: Added DISTINCT to prevent counting duplicates from LEFT JOIN
    $countSql = "SELECT COUNT(DISTINCT docu.no_drf) AS total FROM docu LEFT JOIN users ON docu.user_id = users.username $where";
    $countRes = mysqli_query($link, $countSql);
    if ($countRes) {
        $totalRows = (int)mysqli_fetch_assoc($countRes)['total'];
        mysqli_free_result($countRes);
    }

    // ===== MAIN QUERY =====
    $orderByColumn = mysqli_real_escape_string($link, $currentSortBy);

    // FIX: Added SELECT DISTINCT to prevent duplicate rows caused by LEFT JOIN
    // producing multiple rows when a user_id matches multiple records in the users table
    $sql = "SELECT DISTINCT docu.*, users.name AS user_name
            FROM docu
            LEFT JOIN users ON docu.user_id = users.username
            $where
            ORDER BY docu.$orderByColumn $currentSortOrder";

    if (!$isAll) $sql .= " LIMIT $offset,$perPage";

    $searchResults = mysqli_query($link, $sql);

    // Calculate display range
    if ($totalRows > 0) {
        $startRow = $isAll ? 1         : $offset + 1;
        $endRow   = $isAll ? $totalRows : min($offset + $perPage, $totalRows);
    }
}
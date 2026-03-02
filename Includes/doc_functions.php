<?php

/**

 * ================================================================

 * FILE: includes/doc_functions.php

 * PURPOSE: Helper functions for document management

 * - File path finding

 * - Fuzzy search utilities

 * - Sorting utilities

 * ================================================================

 */



// ============================================

// SECTION 1: FILE PATH FUNCTIONS

// ============================================



/**

 * ✅ ULTIMATE FILE LOCATOR v3.1 - FINAL FIX

 * Find document path with case-insensitive search

 * 

 * @param string $filename - Filename to search

 * @param string $docType - Document type for folder organization

 * @param int $noDrf - DRF number for fallback logic

 * @return string - Full URL path to document

 */

function findDocumentPath($filename, $docType, $noDrf) {
    // 1. Tentukan Base URL (untuk Link HTML)
    // Otomatis deteksi folder aplikasi (misal: /docoline)
    $scriptDir = dirname($_SERVER['SCRIPT_NAME']);
    $baseUrl   = ($scriptDir !== '/' && $scriptDir !== '\\') ? $scriptDir : '';
    // Bersihkan trailing slash jika ada
    $baseUrl   = rtrim($baseUrl, '/\\'); 

    // 2. Tentukan Path Fisik Folder Documents (Absolute Path Server)
    // Asumsi: doc_functions.php ada di folder /Includes/
    // Maka folder documents ada di naik satu level (../documents)
    $baseDocDir = realpath(__DIR__ . '/../documents');
    
    // Fallback jika realpath gagal (misal folder documents belum dibuat)
    if (!$baseDocDir) {
        $baseDocDir = $_SERVER['DOCUMENT_ROOT'] . $baseUrl . '/documents';
    }

    // 3. Sanitasi Filename
    $filename = trim($filename);
    $filename = str_replace('\\', '/', $filename); // Ubah backslash jadi forward slash
    $filename = basename($filename); // Ambil nama file saja (cegah directory traversal)

    if (empty($filename)) {
        return $baseUrl . '/documents/';
    }

    // 4. Persiapan Variable
    // Bersihkan nama folder type (Procedure, Form, dll)
    $safeType = preg_replace('/[^A-Za-z0-9 _\-&]/', '', $docType);
    $safeType = str_replace(' ', '_', $safeType);
    
    // Variabel Path Relatif untuk URL
    $urlRoot = $baseUrl . '/documents/';

    // ============================================================
    // 🔍 CEK 1: APAKAH FILE ADA DI SUB-FOLDER? (Logika Lama)
    // Path: documents/Procedure/NamaFile.pdf
    // ============================================================
    $subFolderPath = $baseDocDir . '/' . $safeType . '/' . $filename;
    
    if (file_exists($subFolderPath) && is_file($subFolderPath)) {
        return $urlRoot . rawurlencode($safeType) . '/' . rawurlencode($filename);
    }

    // Cek folder umum lainnya jika docType tidak ketemu (WI, Form, dll)
    $commonFolders = ['WI', 'Form', 'Procedure', 'Manual', 'MSDS'];
    foreach ($commonFolders as $folder) {
        $testPath = $baseDocDir . '/' . $folder . '/' . $filename;
        if (file_exists($testPath) && is_file($testPath)) {
            return $urlRoot . rawurlencode($folder) . '/' . rawurlencode($filename);
        }
    }

    // ============================================================
    // 🔍 CEK 2: APAKAH FILE ADA DI ROOT DOCUMENTS? (Logika Baru)
    // Path: documents/NamaFile.pdf
    // ============================================================
    $rootPath = $baseDocDir . '/' . $filename;
    
    if (file_exists($rootPath) && is_file($rootPath)) {
        return $urlRoot . rawurlencode($filename);
    }

    // ============================================================
    // 🔍 CEK 3: CASE INSENSITIVE CHECK (Untuk Server Linux)
    // Kadang nama file di DB "File.PDF" tapi di server "file.pdf"
    // ============================================================
    $scanFiles = @scandir($baseDocDir);
    if ($scanFiles) {
        foreach ($scanFiles as $fileServer) {
            if (strtolower($fileServer) === strtolower($filename)) {
                return $urlRoot . rawurlencode($fileServer);
            }
        }
    }

    // ============================================================
    // 🚀 FINAL FALLBACK (Jika File Fisik Tidak Ketemu)
    // Default arahkan ke ROOT (sesuai request Anda agar tidak masuk subfolder)
    // ============================================================
    return $urlRoot . rawurlencode($filename);
}



/**

 * URL-encode path components (preserve slashes)

 * 

 * @param string $path - Path to encode

 * @return string - Encoded path

 */

function rawurlencode_path($path) {

    $parts = explode('/', $path);

    $encoded = array_map('rawurlencode', $parts);

    return implode('/', $encoded);

}



// ============================================

// SECTION 2: FUZZY SEARCH FUNCTIONS

// ============================================



/**

 * Normalize string untuk pencarian fuzzy

 * Menghapus karakter khusus, spasi berlebih, dan lowercase

 * 

 * @param string $str - String to normalize

 * @return string - Normalized string

 */

function normalizeString($str) {

    $str = strtolower(trim($str));

    // Hapus karakter non-alfanumerik kecuali dash dan underscore

    $str = preg_replace('/[^a-z0-9\-_]/', '', $str);

    return $str;

}



/**

 * Generate pattern pencarian fuzzy untuk LIKE query

 * Contoh: "o-w-ffd1_jk-1" -> "%o%w%ffd1%jk%1%"

 * 

 * @param string $keyword - Keyword to create pattern from

 * @return string - Fuzzy pattern for SQL LIKE

 */

function generateFuzzyPattern($keyword) {

    $normalized = normalizeString($keyword);

    if (empty($normalized)) return '';

    

    // Split by dash dan underscore, lalu join dengan wildcard

    $parts = preg_split('/[\-_]+/', $normalized);

    $parts = array_filter($parts);

    

    if (empty($parts)) return '%' . $normalized . '%';

    

    return '%' . implode('%', $parts) . '%';

}



/**

 * Generate multiple search patterns untuk meningkatkan akurasi

 * 

 * @param string $keyword - Search keyword

 * @return array - Array of search patterns

 */

function generateSearchPatterns($keyword) {

    $patterns = [];

    $normalized = normalizeString($keyword);

    

    // Pattern 1: Exact dengan wildcard di awal dan akhir

    $patterns[] = '%' . mysqli_real_escape_string($GLOBALS['link'], $keyword) . '%';

    

    // Pattern 2: Normalized exact

    $patterns[] = '%' . mysqli_real_escape_string($GLOBALS['link'], $normalized) . '%';

    

    // Pattern 3: Fuzzy pattern (split by separator)

    $fuzzy = generateFuzzyPattern($keyword);

    if (!in_array($fuzzy, $patterns)) {

        $patterns[] = mysqli_real_escape_string($GLOBALS['link'], $fuzzy);

    }

    

    // Pattern 4: Each character separated by wildcard (untuk typo berat)

    if (strlen($normalized) >= 3 && strlen($normalized) <= 15) {

        $chars = str_split($normalized);

        $charPattern = '%' . implode('%', $chars) . '%';

        $patterns[] = mysqli_real_escape_string($GLOBALS['link'], $charPattern);

    }

    

    return array_unique($patterns);

}



/**

 * Build WHERE clause untuk fuzzy search pada field tertentu

 * 

 * @param string $field - Database field name

 * @param string $keyword - Search keyword

 * @param mysqli $link - Database connection

 * @return string - WHERE clause string

 */

function buildFuzzyWhereClause($field, $keyword, $link) {

    if (empty(trim($keyword))) return '';

    

    $patterns = generateSearchPatterns($keyword);

    $conditions = [];

    

    foreach ($patterns as $pattern) {

        // Search pada field asli

        $conditions[] = "($field LIKE '$pattern')";

        

        // Search pada normalized field (lowercase, no special chars)

        $conditions[] = "(LOWER(REPLACE(REPLACE(REPLACE($field, '-', ''), '_', ''), ' ', '')) LIKE '" . 

                       str_replace(['%', '_'], ['%%', '__'], strtolower(str_replace(['%', '-', '_', ' '], '', $pattern))) . "')";

    }

    

    return '(' . implode(' OR ', $conditions) . ')';

}



// ============================================

// SECTION 3: SORTING FUNCTIONS

// ============================================



/**

 * Get available sortable columns

 * 

 * @return array - Associative array of column => label

 */

function getSortableColumns() {

    return [

        'no_doc' => 'No. Document',

        'no_drf' => 'DRF',

        'title' => 'Title',

        'tgl_upload' => 'Date',

        'no_rev' => 'Revision',

        'process' => 'Process',

        'section' => 'Section',

        'user_id' => 'Originator',

        'status' => 'Status',

        'doc_type' => 'Type'

    ];

}



/**

 * Generate sort link dengan toggle ASC/DESC

 * 

 * @param string $column - Column to sort by

 * @param string $currentSortBy - Current sort column

 * @param string $currentSortOrder - Current sort order

 * @return string - URL for sorting

 */

function generateSortLink($column, $currentSortBy, $currentSortOrder) {

    // Determine next order (toggle)

    if ($currentSortBy === $column) {

        $nextOrder = ($currentSortOrder === 'ASC') ? 'DESC' : 'ASC';

    } else {

        $nextOrder = 'DESC';

    }

    

    // Build URL dengan semua parameter yang ada

    $params = $_GET;

    $params['sortby'] = $column;

    $params['sortorder'] = $nextOrder;

    

    return '?' . http_build_query($params);

}



/**

 * Get sort icon untuk display

 * 

 * @param string $column - Column name

 * @param string $currentSortBy - Current sort column

 * @param string $currentSortOrder - Current sort order

 * @return string - HTML icon markup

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



/**

 * Build pagination URL

 * 

 * @param int $page_number - Page number to link to

 * @return string - Complete URL with query parameters

 */

function build_page_url($page_number) {

    $params = $_GET;

    $params['page'] = $page_number;

    if (!isset($params['perPage'])) $params['perPage'] = '20';

    if (!isset($params['sort'])) $params['sort'] = 'oldest';

    if (!isset($params['sortby'])) $params['sortby'] = 'no_drf';

    if (!isset($params['sortorder'])) $params['sortorder'] = 'DESC';

    

    return htmlspecialchars($_SERVER['PHP_SELF'] . '?' . http_build_query($params));

}
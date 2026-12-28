<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║   LUQIS PYD SERVICES — Invoice Management System v1.0       ║
 * ║   Single-file PHP application · Shared/cPanel Hosting        ║
 * ╚══════════════════════════════════════════════════════════════╝
 */

// ── Security Headers ────────────────────────────────────────────
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');

session_start();
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
define('CSRF_TOK', $_SESSION['csrf']);

// ── Company Constants (NOT EDITABLE BY USERS) ───────────────────
define('CO_NAME',    'LUQIS System SERVICES (2342501-P)');
define('CO_ADDR1',   '34, Jalan Kilang');
define('CO_ADDR2',   'Taman Red');
define('CO_ADDR3',   '11200 Klfgfd, Selangor D.E.');
define('CO_ADDR4',   'Malaysia');
define('CO_MOBILE',  '+6014-2343554');
define('PAY_TERMS',  '30 days');
define('PAY_EMAIL',  'luqsdrd@gmail.com');
define('PAY_ACCT',   '5129XXXXXXX');
define('PAY_BANK',   'Mayank (Mayank)');
define('PAY_LOC',    'Kuala Lumpur, Malaysia');
define('PAY_SWIFT',  'MSFSGG');
define('CO_FOOTER',  'SDFSDFSFS');

// ── Config & DB ─────────────────────────────────────────────────
$cfg_path  = __DIR__ . DIRECTORY_SEPARATOR . '.inv_cfg.json';
$cfg       = null;
$pdo       = null;
$is_setup  = false;
$setup_err = '';

if (file_exists($cfg_path)) {
    $cfg = json_decode(file_get_contents($cfg_path), true);
}

if ($cfg && is_array($cfg)) {
    try {
        $pdo = new PDO(
            sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $cfg['h'], $cfg['d']),
            $cfg['u'], $cfg['p'],
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
    } catch (PDOException $ex) {
        $is_setup  = true;
        $setup_err = 'Cannot connect: ' . htmlspecialchars($ex->getMessage());
    }
} else {
    $is_setup = true;
}

// ── Helpers ─────────────────────────────────────────────────────
function e($v)   { return htmlspecialchars($v ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'); }
function j($d)   { header('Content-Type: application/json; charset=utf-8'); echo json_encode($d); exit; }
function vcsr()  {
    $t = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!hash_equals(CSRF_TOK, $t)) { http_response_code(403); j(['ok'=>false,'msg'=>'CSRF error']); }
}
function csrf()  { return '<input type="hidden" name="csrf" value="' . CSRF_TOK . '">'; }
function csym($c) {
    static $m = ['USD'=>'$','MYR'=>'RM','EUR'=>'€','GBP'=>'£','SGD'=>'S$','CNY'=>'¥'];
    return $m[$c] ?? $c;
}
function nextNum($pdo) {
    $d = date('dmY');
    $s = $pdo->prepare(
        "SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(invoice_number,'-',-1) AS UNSIGNED)),0)
         FROM invoices WHERE invoice_number LIKE ?"
    );
    $s->execute([$d . '-%']);
    return $d . '-' . ($s->fetchColumn() + 1);
}
function fdate($d) { return $d ? date('j-M-y', strtotime($d)) : ''; }

// ── Setup Handler ───────────────────────────────────────────────
if ($is_setup && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['do_setup'])) {
    $h = trim($_POST['db_host'] ?? 'localhost');
    $d = trim($_POST['db_name'] ?? '');
    $u = trim($_POST['db_user'] ?? '');
    $p = $_POST['db_pass']  ?? '';
    if (!$d || !$u) {
        $setup_err = 'Database name and username are required.';
    } else {
        try {
            $t = new PDO("mysql:host={$h};dbname={$d};charset=utf8mb4", $u, $p,
                         [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

            $t->exec("CREATE TABLE IF NOT EXISTS customers (
                id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                company_name   VARCHAR(255) NOT NULL,
                address        TEXT,
                contact_person VARCHAR(255),
                email          VARCHAR(255),
                phone          VARCHAR(50),
                created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            $t->exec("CREATE TABLE IF NOT EXISTS invoices (
                id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                invoice_number VARCHAR(50) UNIQUE NOT NULL,
                customer_id    INT UNSIGNED,
                invoice_date   DATE NOT NULL,
                due_date       VARCHAR(50) DEFAULT '30 days',
                currency       VARCHAR(10) DEFAULT 'USD',
                qty_unit       VARCHAR(50) DEFAULT 'months',
                remarks        TEXT,
                total_amount   DECIMAL(15,2) DEFAULT 0.00,
                created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_date (invoice_date),
                INDEX idx_cust (customer_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            $t->exec("CREATE TABLE IF NOT EXISTS invoice_items (
                id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                invoice_id  INT UNSIGNED NOT NULL,
                item_name   VARCHAR(255) DEFAULT '',
                description TEXT,
                unit_price  DECIMAL(15,4) DEFAULT 0.0000,
                quantity    DECIMAL(15,4) DEFAULT 1.0000,
                total       DECIMAL(15,2) DEFAULT 0.00,
                sort_order  INT UNSIGNED DEFAULT 0,
                FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            // Sample customers
            $t->exec("INSERT IGNORE INTO customers
                (id, company_name, address, contact_person, email, phone) VALUES
                (1, 'Everready',
                 'TopBox C1701, Bei Chen West Rd. No. 69,\nChaoyang District,\nBeijing, China',
                 'Mr. SWERWERin Shan', 'youEREn@eWERen.com', '+252525'),
                (2, 'Sample Technology Sdn Bhd',
                 'Level 12, Menara Sample, 50000 Kuala Lumpur, Malaysia',
                 'Ahmad Bin Ali', 'ahmad@sampletech.com.my', '+603-22345678')");

            file_put_contents($cfg_path,
                json_encode(['h'=>$h,'d'=>$d,'u'=>$u,'p'=>$p], JSON_PRETTY_PRINT));
            header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?')); exit;

        } catch (PDOException $ex) {
            $setup_err = htmlspecialchars($ex->getMessage());
        }
    }
}

// ── AJAX Action Handlers ────────────────────────────────────────
$action = trim($_REQUEST['action'] ?? '');
if ($pdo && $action) {
    switch ($action) {

        case 'list_customers':
            $rows = $pdo->query("SELECT * FROM customers ORDER BY company_name")->fetchAll();
            j(['ok'=>true,'data'=>$rows]);

        case 'save_customer':
            vcsr();
            $id   = (int)($_POST['id'] ?? 0);
            $name = trim($_POST['company_name']   ?? '');
            $addr = trim($_POST['address']         ?? '');
            $cp   = trim($_POST['contact_person']  ?? '');
            $em   = trim($_POST['email']           ?? '');
            $ph   = trim($_POST['phone']           ?? '');
            if (!$name) j(['ok'=>false,'msg'=>'Company name is required.']);
            if ($id) {
                $s = $pdo->prepare("UPDATE customers SET company_name=?,address=?,contact_person=?,email=?,phone=? WHERE id=?");
                $s->execute([$name,$addr,$cp,$em,$ph,$id]);
            } else {
                $s = $pdo->prepare("INSERT INTO customers (company_name,address,contact_person,email,phone) VALUES (?,?,?,?,?)");
                $s->execute([$name,$addr,$cp,$em,$ph]);
                $id = (int)$pdo->lastInsertId();
            }
            j(['ok'=>true,'id'=>$id]);

        case 'del_customer':
            vcsr();
            $id = (int)($_POST['id'] ?? 0);
            if ($id) $pdo->prepare("DELETE FROM customers WHERE id=?")->execute([$id]);
            j(['ok'=>true]);

        case 'del_invoice':
            vcsr();
            $id = (int)($_POST['id'] ?? 0);
            if ($id) $pdo->prepare("DELETE FROM invoices WHERE id=?")->execute([$id]);
            j(['ok'=>true]);

        case 'dup_invoice':
            vcsr();
            $id = (int)($_POST['id'] ?? 0);
            $s  = $pdo->prepare("SELECT * FROM invoices WHERE id=?");
            $s->execute([$id]);
            $inv = $s->fetch();
            if (!$inv) j(['ok'=>false,'msg'=>'Invoice not found.']);

            $newNum = nextNum($pdo);
            $ins = $pdo->prepare(
                "INSERT INTO invoices
                 (invoice_number,customer_id,invoice_date,due_date,currency,qty_unit,remarks,total_amount)
                 VALUES (?,?,?,?,?,?,?,?)"
            );
            $ins->execute([
                $newNum, $inv['customer_id'], date('Y-m-d'), $inv['due_date'],
                $inv['currency'], $inv['qty_unit'], $inv['remarks'], $inv['total_amount']
            ]);
            $newId = (int)$pdo->lastInsertId();

            $is2 = $pdo->prepare("SELECT * FROM invoice_items WHERE invoice_id=? ORDER BY sort_order");
            $is2->execute([$id]);
            $ii = $pdo->prepare(
                "INSERT INTO invoice_items
                 (invoice_id,item_name,description,unit_price,quantity,total,sort_order)
                 VALUES (?,?,?,?,?,?,?)"
            );
            foreach ($is2->fetchAll() as $row) {
                $ii->execute([
                    $newId,$row['item_name'],$row['description'],
                    $row['unit_price'],$row['quantity'],$row['total'],$row['sort_order']
                ]);
            }
            j(['ok'=>true,'id'=>$newId,'num'=>$newNum]);

        default:
            j(['ok'=>false,'msg'=>'Unknown action']);
    }
}

// ── Save Invoice Form Handler ───────────────────────────────────
if ($pdo && $_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['save_invoice'])) {
    $ct = $_POST['csrf'] ?? '';
    if (!hash_equals(CSRF_TOK, $ct)) die('Invalid CSRF token.');

    $inv_id  = (int)($_POST['invoice_id'] ?? 0);
    $cust_id = ((int)($_POST['customer_id'] ?? 0)) ?: null;
    $inv_dt  = $_POST['invoice_date'] ?? date('Y-m-d');
    $due_dt  = trim($_POST['due_date'] ?? '30 days') ?: '30 days';
    $curr    = in_array($_POST['currency'] ?? '', ['USD','MYR','EUR','GBP','SGD','CNY'])
               ? $_POST['currency'] : 'USD';
    $qty_u   = trim($_POST['qty_unit'] ?? 'months') ?: 'months';
    $remarks = trim($_POST['remarks'] ?? '');

    $dt_obj  = DateTime::createFromFormat('Y-m-d', $inv_dt);
    $inv_dt  = $dt_obj ? $dt_obj->format('Y-m-d') : date('Y-m-d');

    $inames  = $_POST['iname']  ?? [];
    $idescs  = $_POST['idesc']  ?? [];
    $iprices = $_POST['iprice'] ?? [];
    $iqtys   = $_POST['iqty']   ?? [];

    $grand = 0.00;
    $rows  = [];
    $n     = count($inames);
    for ($i = 0; $i < $n; $i++) {
        $nm = trim($inames[$i]  ?? '');
        $ds = trim($idescs[$i]  ?? '');
        $pr = round(abs((float)($iprices[$i] ?? 0)), 4);
        $qt = round(abs((float)($iqtys[$i]   ?? 0)), 4);
        $tt = round($pr * $qt, 2);
        $grand += $tt;
        $rows[] = [$nm, $ds, $pr, $qt, $tt, $i];
    }
    $grand = round($grand, 2);

    if ($inv_id > 0) {
        $s = $pdo->prepare(
            "UPDATE invoices SET customer_id=?,invoice_date=?,due_date=?,currency=?,
             qty_unit=?,remarks=?,total_amount=?,updated_at=NOW() WHERE id=?"
        );
        $s->execute([$cust_id,$inv_dt,$due_dt,$curr,$qty_u,$remarks,$grand,$inv_id]);
        $pdo->prepare("DELETE FROM invoice_items WHERE invoice_id=?")->execute([$inv_id]);
    } else {
        $num = nextNum($pdo);
        $s   = $pdo->prepare(
            "INSERT INTO invoices
             (invoice_number,customer_id,invoice_date,due_date,currency,qty_unit,remarks,total_amount)
             VALUES (?,?,?,?,?,?,?,?)"
        );
        $s->execute([$num,$cust_id,$inv_dt,$due_dt,$curr,$qty_u,$remarks,$grand]);
        $inv_id = (int)$pdo->lastInsertId();
    }

    $ii = $pdo->prepare(
        "INSERT INTO invoice_items
         (invoice_id,item_name,description,unit_price,quantity,total,sort_order)
         VALUES (?,?,?,?,?,?,?)"
    );
    foreach ($rows as $r) {
        $ii->execute(array_merge([$inv_id], $r));
    }

    $redir = isset($_POST['save_print'])
           ? '?page=invoice_view&id=' . $inv_id
           : '?page=dashboard&saved=1';
    header("Location: $redir"); exit;
}

// ── Page Routing & Data Loading ─────────────────────────────────
$page = $is_setup ? 'setup' : trim($_GET['page'] ?? 'dashboard');
$valid_pages = ['dashboard','customers','invoice_new','invoice_edit','invoice_view'];
if (!in_array($page, $valid_pages)) $page = 'dashboard';

// Dashboard
$inv_list = [];
$stats    = ['total'=>0,'month'=>0,'custs'=>0];
if ($pdo && $page === 'dashboard') {
    $q = '%' . trim($_GET['q'] ?? '') . '%';
    $s = $pdo->prepare(
        "SELECT i.id, i.invoice_number, i.invoice_date, i.due_date, i.currency,
                i.total_amount, COALESCE(c.company_name,'(no customer)') AS company_name
         FROM invoices i LEFT JOIN customers c ON c.id=i.customer_id
         WHERE i.invoice_number LIKE ? OR c.company_name LIKE ?
         ORDER BY i.created_at DESC LIMIT 300"
    );
    $s->execute([$q,$q]);
    $inv_list = $s->fetchAll();
    $stats['total'] = (int)$pdo->query("SELECT COUNT(*) FROM invoices")->fetchColumn();
    $stats['month'] = (int)$pdo->query(
        "SELECT COUNT(*) FROM invoices WHERE MONTH(invoice_date)=MONTH(NOW())
         AND YEAR(invoice_date)=YEAR(NOW())")->fetchColumn();
    $stats['custs'] = (int)$pdo->query("SELECT COUNT(*) FROM customers")->fetchColumn();
}

// Customers page
$cust_page = [];
if ($pdo && $page === 'customers') {
    $cust_page = $pdo->query(
        "SELECT c.*, COALESCE(COUNT(i.id),0) AS inv_count
         FROM customers c LEFT JOIN invoices i ON i.customer_id=c.id
         GROUP BY c.id ORDER BY c.company_name"
    )->fetchAll();
}

// Customer dropdown for invoice form
$cust_opts = [];
if ($pdo && in_array($page, ['invoice_new','invoice_edit'])) {
    $cust_opts = $pdo->query(
        "SELECT id,company_name,address,contact_person FROM customers ORDER BY company_name"
    )->fetchAll();
}

// Edit invoice
$edit_inv   = null;
$edit_items = [];
if ($pdo && $page === 'invoice_edit') {
    $xid = (int)($_GET['id'] ?? 0);
    if ($xid) {
        $s = $pdo->prepare("SELECT * FROM invoices WHERE id=?");
        $s->execute([$xid]);
        $edit_inv = $s->fetch();
        if ($edit_inv) {
            $s2 = $pdo->prepare("SELECT * FROM invoice_items WHERE invoice_id=? ORDER BY sort_order");
            $s2->execute([$xid]);
            $edit_items = $s2->fetchAll();
        }
    }
    if (!$edit_inv) { header('Location: ?page=dashboard'); exit; }
}

// View invoice
$view_inv   = null;
$view_items = [];
if ($pdo && $page === 'invoice_view') {
    $xid = (int)($_GET['id'] ?? 0);
    if ($xid) {
        $s = $pdo->prepare(
            "SELECT i.*, c.company_name, c.address, c.contact_person
             FROM invoices i LEFT JOIN customers c ON c.id=i.customer_id
             WHERE i.id=?"
        );
        $s->execute([$xid]);
        $view_inv = $s->fetch();
        if ($view_inv) {
            $s2 = $pdo->prepare("SELECT * FROM invoice_items WHERE invoice_id=? ORDER BY sort_order");
            $s2->execute([$xid]);
            $view_items = $s2->fetchAll();
        }
    }
    if (!$view_inv) { header('Location: ?page=dashboard'); exit; }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php
    if ($page === 'invoice_view' && $view_inv) echo 'Invoice ' . e($view_inv['invoice_number']) . ' – ';
    echo 'LUQIS PYD SERVICES Invoice System';
?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:ital,wght@0,300;0,400;0,500;0,600;0,700;0,800;1,400&family=Dancing+Script:wght@600&display=swap" rel="stylesheet">
<style>
/* ============================================================
   CSS RESET & VARIABLES
   ============================================================ */
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --navy:   #1a2744;
  --navy2:  #243560;
  --navy3:  #0f1a30;
  --gold:   #c9933b;
  --gold2:  #e8b055;
  --gold3:  #f5c970;
  --green:  #22c55e;
  --red:    #ef4444;
  --amber:  #f59e0b;
  --text:   #1e293b;
  --muted:  #64748b;
  --border: #e2e8f0;
  --bg:     #f1f5f9;
  --card:   #ffffff;
  --font:   'Inter',-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;
  --r:      8px;
  --sh:     0 1px 3px rgba(0,0,0,.08),0 1px 2px rgba(0,0,0,.05);
  --sh2:    0 4px 16px rgba(0,0,0,.1),0 2px 6px rgba(0,0,0,.06);
}
html{scroll-behavior:smooth}
body{font-family:var(--font);background:var(--bg);color:var(--text);font-size:14px;line-height:1.5;min-height:100vh}
a{color:var(--navy);text-decoration:none}
a:hover{color:var(--gold)}
img{max-width:100%}

/* ============================================================
   NAVIGATION
   ============================================================ */
.nav{
  background:linear-gradient(90deg,var(--navy3) 0%,var(--navy) 60%,var(--navy2) 100%);
  height:58px;display:flex;align-items:center;padding:0 24px;gap:0;
  box-shadow:0 2px 12px rgba(0,0,0,.25);position:sticky;top:0;z-index:200;
}
.nav-brand{
  font-size:15px;font-weight:800;color:#fff;margin-right:28px;white-space:nowrap;
  letter-spacing:.3px;display:flex;align-items:center;gap:10px;
}
.nav-brand-logo{
  width:28px;height:28px;background:var(--gold);border-radius:6px;
  display:flex;align-items:center;justify-content:center;
  font-size:12px;font-weight:900;color:var(--navy);letter-spacing:0;
}
.nav-brand span{color:var(--gold3)}
.nav-links{display:flex;gap:2px;flex:1;align-items:center}
.nav-link{
  color:rgba(255,255,255,.7);padding:7px 14px;border-radius:6px;
  font-size:13px;font-weight:500;transition:all .15s;white-space:nowrap;
}
.nav-link:hover{background:rgba(255,255,255,.1);color:#fff}
.nav-link.active{background:rgba(255,255,255,.12);color:#fff}
.nav-spacer{flex:1}
.nav-btn-new{
  background:var(--gold);color:var(--navy);padding:7px 18px;border-radius:6px;
  font-size:13px;font-weight:700;transition:all .15s;white-space:nowrap;
  display:flex;align-items:center;gap:6px;
}
.nav-btn-new:hover{background:var(--gold2);color:var(--navy)}

/* ============================================================
   LAYOUT
   ============================================================ */
.wrap{max-width:1200px;margin:0 auto;padding:28px 20px}
.ph{display:flex;align-items:center;justify-content:space-between;margin-bottom:24px;gap:16px;flex-wrap:wrap}
.ph-title{font-size:22px;font-weight:800;color:var(--navy);letter-spacing:-.3px}
.ph-sub{font-size:13px;color:var(--muted);margin-top:2px}

/* ============================================================
   CARDS
   ============================================================ */
.card{background:var(--card);border-radius:var(--r);box-shadow:var(--sh);overflow:hidden}
.card-hd{
  padding:16px 20px;border-bottom:1px solid var(--border);
  display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;
}
.card-hd-title{font-size:14px;font-weight:700;color:var(--navy)}
.card-bd{padding:20px}

/* ============================================================
   STATS
   ============================================================ */
.stats-row{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px;margin-bottom:22px}
.stat{background:var(--card);border-radius:var(--r);padding:18px 20px;box-shadow:var(--sh);
      border-left:4px solid var(--navy)}
.stat.green{border-left-color:var(--green)}
.stat.gold{border-left-color:var(--gold)}
.stat-val{font-size:28px;font-weight:800;color:var(--navy);line-height:1.1;margin-bottom:4px}
.stat.green .stat-val{color:var(--green)}
.stat.gold  .stat-val{color:var(--gold)}
.stat-lbl{font-size:11px;color:var(--muted);text-transform:uppercase;letter-spacing:.5px;font-weight:600}

/* ============================================================
   TABLES
   ============================================================ */
.tbl-wrap{overflow-x:auto}
table.dtbl{width:100%;border-collapse:collapse}
.dtbl th{
  background:#f8fafc;color:var(--muted);font-size:11px;font-weight:700;
  text-transform:uppercase;letter-spacing:.5px;padding:10px 14px;
  text-align:left;border-bottom:2px solid var(--border);white-space:nowrap;
}
.dtbl td{padding:13px 14px;border-bottom:1px solid var(--border);vertical-align:middle;font-size:13px}
.dtbl tr:last-child td{border-bottom:none}
.dtbl tbody tr:hover td{background:#fafbfc}
.dtbl .num{font-weight:700;color:var(--navy);font-size:12.5px}
.dtbl .amt{font-weight:700;color:var(--navy);text-align:right}

/* ============================================================
   BADGES
   ============================================================ */
.badge{
  display:inline-flex;align-items:center;padding:2px 9px;border-radius:99px;
  font-size:11px;font-weight:700;letter-spacing:.3px;
}
.b-USD{background:#dbeafe;color:#1d4ed8}
.b-MYR{background:#dcfce7;color:#15803d}
.b-EUR{background:#f3e8ff;color:#7c3aed}
.b-GBP{background:#fce7f3;color:#be185d}
.b-SGD{background:#fff7ed;color:#c2410c}
.b-CNY{background:#fef2f2;color:#b91c1c}

/* ============================================================
   BUTTONS
   ============================================================ */
.btn{
  display:inline-flex;align-items:center;gap:6px;padding:8px 16px;
  border:none;border-radius:6px;font-family:var(--font);font-size:13px;
  font-weight:600;cursor:pointer;transition:all .15s;white-space:nowrap;
  text-decoration:none;line-height:1;
}
.btn-primary{background:var(--navy);color:#fff}
.btn-primary:hover{background:var(--navy3);color:#fff}
.btn-gold{background:var(--gold);color:var(--navy)}
.btn-gold:hover{background:var(--gold2);color:var(--navy)}
.btn-success{background:var(--green);color:#fff}
.btn-success:hover{background:#16a34a;color:#fff}
.btn-danger{background:var(--red);color:#fff}
.btn-danger:hover{background:#dc2626;color:#fff}
.btn-ghost{background:transparent;color:var(--muted);border:1px solid var(--border)}
.btn-ghost:hover{background:var(--bg);color:var(--text)}
.btn-sm{padding:5px 10px;font-size:12px}
.btn-xs{padding:3px 8px;font-size:11px}
.btn-icon{padding:6px 8px}
.btn-group{display:flex;gap:6px;align-items:center;flex-wrap:wrap}

/* ============================================================
   FORMS
   ============================================================ */
.fg{margin-bottom:14px}
.fg label{
  display:block;font-size:11px;font-weight:700;color:var(--muted);
  text-transform:uppercase;letter-spacing:.5px;margin-bottom:5px;
}
.fc{
  width:100%;padding:9px 11px;border:1.5px solid var(--border);
  border-radius:6px;font-family:var(--font);font-size:13.5px;
  color:var(--text);background:#fff;transition:border-color .15s;outline:none;
}
.fc:focus{border-color:var(--navy);box-shadow:0 0 0 3px rgba(26,39,68,.08)}
.fc[readonly]{background:#f8fafc;color:var(--muted);cursor:default}
select.fc{cursor:pointer}
textarea.fc{resize:vertical;min-height:88px;line-height:1.5}
.frow{display:grid;gap:14px}
.fr2{grid-template-columns:1fr 1fr}
.fr3{grid-template-columns:1fr 1fr 1fr}
.fr4{grid-template-columns:1fr 1fr 1fr 1fr}

/* ============================================================
   SECTION HEADERS
   ============================================================ */
.sec-hd{
  font-size:11px;font-weight:800;color:var(--navy);text-transform:uppercase;
  letter-spacing:.8px;margin-bottom:14px;padding-bottom:8px;
  border-bottom:2px solid var(--navy);display:flex;align-items:center;gap:8px;
}
.sec-hd .ico{
  width:20px;height:20px;background:var(--navy);border-radius:4px;
  display:flex;align-items:center;justify-content:center;color:#fff;font-size:10px;
}

/* ============================================================
   INVOICE ITEMS TABLE (FORM)
   ============================================================ */
.items-wrap{overflow-x:auto;margin-bottom:0}
table.itbl{width:100%;border-collapse:collapse;min-width:680px}
.itbl thead tr th{
  background:var(--navy);color:rgba(255,255,255,.9);font-size:11px;
  font-weight:600;padding:10px 8px;text-align:left;white-space:nowrap;
}
.itbl thead tr th.ar{text-align:right}
.itbl tbody tr td{padding:4px 4px;border-bottom:1px solid var(--border);vertical-align:top}
.itbl tbody tr:last-child td{border-bottom:none}
.itbl tbody tr:hover td{background:#fafbfd}
.ii{
  width:100%;padding:7px 8px;border:1.5px solid transparent;
  border-radius:5px;font-family:var(--font);font-size:13px;
  background:transparent;outline:none;color:var(--text);transition:all .15s;
}
.ii:focus{border-color:var(--navy);background:#fff;box-shadow:0 0 0 2px rgba(26,39,68,.07)}
.ii.ar{text-align:right}
.itbl .itotal{
  padding:7px 8px;font-size:13px;font-weight:700;color:var(--navy);
  text-align:right;background:transparent;min-width:90px;
}
.col-item{width:18%}.col-desc{width:34%}.col-price{width:16%}
.col-qty{width:12%}.col-total{width:14%}.col-del{width:6%}

/* Grand Total */
.grand-wrap{display:flex;justify-content:flex-end;padding:14px 8px;border-top:2px solid var(--navy)}
.grand-box{display:flex;align-items:center;gap:16px}
.grand-lbl{font-size:13px;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:.5px}
.grand-val{font-size:22px;font-weight:800;color:var(--navy);min-width:130px;text-align:right}
.grand-sym{font-size:18px;font-weight:600;color:var(--gold)}

/* ============================================================
   MODALS
   ============================================================ */
.moverlay{
  position:fixed;inset:0;background:rgba(0,0,0,.55);
  display:flex;align-items:center;justify-content:center;
  z-index:900;opacity:0;visibility:hidden;transition:all .2s;
}
.moverlay.open{opacity:1;visibility:visible}
.modal{
  background:#fff;border-radius:12px;padding:26px;
  width:90%;max-width:540px;box-shadow:0 24px 64px rgba(0,0,0,.2);
  transform:scale(.95);transition:transform .2s;max-height:90vh;overflow-y:auto;
}
.moverlay.open .modal{transform:scale(1)}
.modal.sm{max-width:400px}
.mhd{display:flex;align-items:center;justify-content:space-between;margin-bottom:20px}
.mhd-title{font-size:16px;font-weight:800;color:var(--navy)}
.mclose{
  background:none;border:none;cursor:pointer;color:var(--muted);
  font-size:22px;line-height:1;padding:2px 6px;border-radius:4px;transition:all .15s;
}
.mclose:hover{background:var(--bg);color:var(--text)}
.mft{display:flex;gap:8px;justify-content:flex-end;margin-top:20px;padding-top:16px;border-top:1px solid var(--border)}

/* ============================================================
   SEARCH
   ============================================================ */
.sbox{position:relative}
.sbox input{padding-left:36px;min-width:240px}
.sico{
  position:absolute;left:10px;top:50%;transform:translateY(-50%);
  color:var(--muted);pointer-events:none;font-size:14px;
}

/* ============================================================
   TOAST
   ============================================================ */
.toasts{
  position:fixed;bottom:24px;right:24px;z-index:9999;
  display:flex;flex-direction:column;gap:8px;pointer-events:none;
}
.toast{
  padding:12px 20px;border-radius:8px;color:#fff;font-size:13px;
  font-weight:600;box-shadow:var(--sh2);animation:tIn .3s ease;
  max-width:320px;pointer-events:auto;
}
.t-ok{background:var(--green)}.t-err{background:var(--red)}.t-info{background:var(--navy)}
@keyframes tIn{from{transform:translateX(120%);opacity:0}to{transform:translateX(0);opacity:1}}
@keyframes tOut{from{opacity:1}to{opacity:0;transform:translateX(120%)}}
.toast.out{animation:tOut .3s ease forwards}

/* ============================================================
   SETUP WIZARD
   ============================================================ */
.setup-bg{
  min-height:100vh;display:flex;align-items:center;justify-content:center;
  background:linear-gradient(135deg,var(--navy3) 0%,var(--navy) 50%,var(--navy2) 100%);
  padding:20px;
}
.setup-card{
  background:#fff;border-radius:16px;padding:42px 40px;
  width:100%;max-width:480px;box-shadow:0 24px 80px rgba(0,0,0,.3);
}
.setup-logo{text-align:center;margin-bottom:32px}
.setup-logo h1{
  font-size:30px;font-weight:900;color:var(--navy);
  letter-spacing:-.5px;margin-bottom:6px;
}
.setup-logo h1 span{color:var(--gold)}
.setup-logo p{color:var(--muted);font-size:12.5px}
.setup-step{
  background:linear-gradient(90deg,var(--navy) 0%,var(--navy2) 100%);
  color:#fff;border-radius:8px;padding:12px 16px;margin-bottom:24px;
  font-size:12.5px;line-height:1.5;
}
.err-box{background:#fef2f2;border:1px solid #fecaca;color:#991b1b;
         border-radius:6px;padding:12px 14px;margin-bottom:16px;font-size:13px}

/* ============================================================
   INVOICE PRINT WRAPPER
   ============================================================ */
.print-bg{
  background:#d8d8d8;min-height:100vh;padding:24px 16px;
  display:flex;flex-direction:column;align-items:center;
}
.print-bar{
  width:100%;max-width:794px;display:flex;gap:8px;
  margin-bottom:16px;align-items:center;flex-wrap:wrap;
}
.print-bar .lbl{font-size:12px;font-weight:600;color:#555;margin-left:auto}

/* A4 Page */
.inv-page{
  background:#fff;width:794px;min-height:1122px;
  padding:48px 56px 40px;box-shadow:0 4px 40px rgba(0,0,0,.18);
  position:relative;display:flex;flex-direction:column;
  font-family:'Helvetica Neue',Arial,Helvetica,sans-serif;
  font-size:9.5pt;color:#222;line-height:1.45;
}

/* Invoice Header */
.inv-hdr{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:14px}
.inv-title{font-size:22pt;font-weight:700;color:#111;line-height:1}

/* LUQIS Logo */
.luqis-logo{text-align:right;line-height:0}
.luqis-logo img{height:72px;width:auto;display:inline-block;max-width:200px}

/* From section */
.inv-from{margin-bottom:18px}
.inv-from-lbl{font-size:8.5pt;font-weight:700;margin-bottom:4px;color:#111}
.inv-from-info{font-size:8.5pt;color:#444;line-height:1.65}

/* Bill To + Meta row */
.inv-meta-row{display:flex;align-items:flex-start;gap:16px;margin-bottom:18px}
.inv-bto{flex:1}
.inv-bto-lbl{font-size:8.5pt;font-weight:700;margin-bottom:4px;color:#111}
.inv-bto-info{font-size:8.5pt;color:#444;line-height:1.65}
.inv-meta-tbl{flex:0 0 auto;margin-left:auto}
.inv-meta-tbl table{border-collapse:collapse}
.inv-meta-tbl td{font-size:8.5pt;padding:2px 0;vertical-align:top}
.inv-meta-tbl td:first-child{font-weight:700;padding-right:18px;white-space:nowrap}
.inv-meta-tbl td:last-child{text-align:right;white-space:nowrap}

/* Divider */
.inv-hr{border:none;border-top:1.5px solid #333;margin:12px 0}
.inv-hr2{border:none;border-top:1px solid #bbb;margin:10px 0}

/* Items table */
table.inv-itbl{width:100%;border-collapse:collapse}
.inv-itbl th{
  font-size:8.5pt;font-weight:700;padding:6px 8px;
  border-bottom:1px solid #bbb;text-align:left;
}
.inv-itbl th.ar{text-align:right}
.inv-itbl td{font-size:8.5pt;padding:4px 8px;vertical-align:top}
.inv-itbl td.ar{text-align:right}
.inv-itbl .th-sub{font-weight:400;font-size:7.5pt;color:#777;display:block}
.inv-itbl .iname{font-weight:700;display:block}
.inv-itbl .idesc{font-size:8pt;color:#555;display:block;margin-top:1px}
.inv-itbl .inum{color:#555}
.inv-items-space{flex:1;min-height:40px}

/* Total */
.inv-total-row{
  display:flex;justify-content:flex-end;align-items:baseline;
  gap:28px;padding:10px 8px;
}
.inv-total-lbl{font-size:14pt;font-weight:900;color:#111;letter-spacing:3px}
.inv-total-amt{
  font-size:14pt;font-weight:900;color:#111;
  border-bottom:2.5px solid #111;padding-bottom:2px;
  min-width:110px;text-align:right;
}

/* Remarks */
.inv-remarks{margin:12px 0}
.inv-rmk-lbl{font-size:8.5pt;font-weight:700;margin-bottom:6px}
.inv-rmk-box{
  border:1px dashed #aaa;padding:10px 12px;min-height:76px;
  font-size:8.5pt;color:#555;white-space:pre-wrap;line-height:1.5;
}

/* Payment */
.inv-pay{font-size:8.5pt;margin:12px 0}
.inv-pay p{margin-bottom:3px}

/* Signature */
.inv-sigs{display:flex;justify-content:space-between;margin:18px 0 6px;align-items:flex-end}
.inv-sig{flex:0 0 40%}
.inv-sig-line{border-top:1.5px solid #444;margin-bottom:6px}
.inv-sig-lbl{font-size:8.5pt;color:#444}
.inv-sig-note{font-size:7pt;color:#888;margin-bottom:5px;text-align:center}

/* Footer */
.inv-footer{
  margin-top:auto;padding-top:10px;
  border-top:1px solid #bbb;text-align:center;
  font-size:7.5pt;color:#888;
}

/* ============================================================
   EMPTY STATE
   ============================================================ */
.empty{text-align:center;padding:56px 24px;color:var(--muted)}
.empty svg{width:56px;height:56px;margin:0 auto 14px;opacity:.25}
.empty h3{font-size:15px;font-weight:700;color:var(--text);margin-bottom:6px}
.empty p{font-size:13px}

/* ============================================================
   MISC
   ============================================================ */
.del-row-btn{
  background:none;border:none;cursor:pointer;color:#ccc;
  font-size:16px;padding:6px 8px;border-radius:4px;transition:all .15s;
  font-family:var(--font);
}
.del-row-btn:hover{background:#fee2e2;color:var(--red)}
.success-bar{
  background:#dcfce7;border:1px solid #86efac;color:#166534;
  border-radius:6px;padding:11px 16px;margin-bottom:16px;font-size:13px;
  display:flex;align-items:center;gap:8px;
}
.warn-bar{background:#fffbeb;border:1px solid #fde68a;color:#92400e;
          border-radius:6px;padding:11px 16px;margin-bottom:16px;font-size:13px}

/* ============================================================
   RESPONSIVE
   ============================================================ */
@media(max-width:900px){
  .inv-page{width:100%;padding:28px 24px}
  .fr2,.fr3,.fr4{grid-template-columns:1fr}
  .print-bg{padding:12px 8px}
}
@media(max-width:600px){
  .nav{padding:0 14px}
  .nav-brand{font-size:13px;margin-right:16px}
  .wrap{padding:18px 12px}
  .stats-row{grid-template-columns:1fr 1fr}
}

/* ============================================================
   PRINT MEDIA — A4 PDF OUTPUT
   ============================================================ */
@media print{
  *{-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important;color-adjust:exact!important}
  html,body{background:#fff!important;margin:0!important;padding:0!important}
  .nav,.print-bar,.toasts,.btn{display:none!important}
  .print-bg{background:#fff!important;padding:0!important;min-height:unset!important;display:block!important}
  .inv-page{
    width:210mm!important;min-height:297mm!important;
    box-shadow:none!important;
    padding:14mm 16mm!important;
    margin:0!important;
    font-size:9pt!important;
  }
  .luqis-logo img{height:64px!important;width:auto!important;max-width:180px!important}
  @page{size:A4 portrait;margin:0mm}
}
</style>
</head>
<body>
<?php if ($is_setup): ?>
<!-- ============================================================
     SETUP WIZARD
     ============================================================ -->
<div class="setup-bg">
  <div class="setup-card">
    <div class="setup-logo">
      <h1>LUQIS <span>PYD</span></h1>
      <p>Invoice Management System — First-time Setup</p>
    </div>
    <?php if ($setup_err): ?>
      <div class="err-box">⚠ <?= $setup_err ?></div>
    <?php endif; ?>
    <div class="setup-step">
      Enter your MySQL database credentials below. The system will create all required
      tables and sample data automatically.
    </div>
    <form method="POST">
      <div class="fg">
        <label>MySQL Host</label>
        <input type="text" class="fc" name="db_host"
               value="<?= e($_POST['db_host'] ?? 'localhost') ?>" placeholder="localhost">
      </div>
      <div class="frow fr2">
        <div class="fg">
          <label>Database Name <span style="color:var(--red)">*</span></label>
          <input type="text" class="fc" name="db_name"
                 value="<?= e($_POST['db_name'] ?? '') ?>" placeholder="invoicedb" required>
        </div>
        <div class="fg">
          <label>Username <span style="color:var(--red)">*</span></label>
          <input type="text" class="fc" name="db_user"
                 value="<?= e($_POST['db_user'] ?? '') ?>" placeholder="dbuser" required>
        </div>
      </div>
      <div class="fg">
        <label>Password</label>
        <input type="password" class="fc" name="db_pass" placeholder="(leave blank if none)">
      </div>
      <button type="submit" name="do_setup" class="btn btn-primary" style="width:100%;justify-content:center;padding:12px">
        ⚡ Test Connection &amp; Setup Database
      </button>
    </form>
  </div>
</div>
<?php else: /* ─── MAIN APP ─── */ ?>

<?php if ($page !== 'invoice_view'): ?>
<!-- ============================================================
     NAVIGATION
     ============================================================ -->
<nav class="nav">
  <div class="nav-brand">
    <div class="nav-brand-logo">L</div>
    LUQIS <span>PYD</span>
  </div>
  <div class="nav-links">
    <a href="?page=dashboard"     class="nav-link <?= $page==='dashboard'?'active':'' ?>">📋 Dashboard</a>
    <a href="?page=customers"     class="nav-link <?= $page==='customers'?'active':'' ?>">👥 Customers</a>
    <?php if (in_array($page,['invoice_edit','invoice_new'])): ?>
      <a href="?page=<?= e($page) ?><?= $page==='invoice_edit'?'&id='.(int)($_GET['id']??0):'' ?>"
         class="nav-link active">
        <?= $page==='invoice_edit' ? '✏️ Edit Invoice' : '📄 New Invoice' ?>
      </a>
    <?php endif; ?>
  </div>
  <div class="nav-spacer"></div>
  <a href="?page=invoice_new" class="nav-btn-new">+ New Invoice</a>
</nav>
<?php endif; ?>

<?php /* ─── DASHBOARD ─── */ if ($page === 'dashboard'): ?>
<div class="wrap">
  <div class="ph">
    <div>
      <div class="ph-title">Invoices</div>
      <div class="ph-sub">Manage and track all your invoices</div>
    </div>
    <a href="?page=invoice_new" class="btn btn-gold">+ New Invoice</a>
  </div>

  <?php if (isset($_GET['saved'])): ?>
    <div class="success-bar">✅ Invoice saved successfully.</div>
  <?php endif; ?>

  <!-- Stats -->
  <div class="stats-row">
    <div class="stat">
      <div class="stat-val"><?= $stats['total'] ?></div>
      <div class="stat-lbl">Total Invoices</div>
    </div>
    <div class="stat green">
      <div class="stat-val"><?= $stats['month'] ?></div>
      <div class="stat-lbl">This Month</div>
    </div>
    <div class="stat gold">
      <div class="stat-val"><?= $stats['custs'] ?></div>
      <div class="stat-lbl">Customers</div>
    </div>
  </div>

  <!-- Invoice Table -->
  <div class="card">
    <div class="card-hd">
      <div class="card-hd-title">All Invoices</div>
      <form method="GET" style="display:flex;gap:8px;align-items:center">
        <input type="hidden" name="page" value="dashboard">
        <div class="sbox">
          <span class="sico">🔍</span>
          <input type="text" class="fc" name="q"
                 value="<?= e($_GET['q'] ?? '') ?>"
                 placeholder="Search invoice # or customer…"
                 style="padding-left:34px;min-width:260px">
        </div>
        <button type="submit" class="btn btn-ghost btn-sm">Search</button>
        <?php if (!empty($_GET['q'])): ?>
          <a href="?page=dashboard" class="btn btn-ghost btn-sm">✕ Clear</a>
        <?php endif; ?>
      </form>
    </div>
    <div class="tbl-wrap">
      <?php if (empty($inv_list)): ?>
        <div class="empty">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
            <path d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
          </svg>
          <h3>No invoices found</h3>
          <p><?= !empty($_GET['q']) ? 'Try a different search term.' : 'Create your first invoice to get started.' ?></p>
        </div>
      <?php else: ?>
      <table class="dtbl">
        <thead>
          <tr>
            <th>Invoice #</th>
            <th>Customer</th>
            <th>Date</th>
            <th>Due Date</th>
            <th>Currency</th>
            <th style="text-align:right">Total</th>
            <th style="text-align:center">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($inv_list as $inv): ?>
          <tr>
            <td>
              <a href="?page=invoice_view&id=<?= $inv['id'] ?>" class="num">
                <?= e($inv['invoice_number']) ?>
              </a>
            </td>
            <td><?= e($inv['company_name']) ?></td>
            <td><?= fdate($inv['invoice_date']) ?></td>
            <td><?= e($inv['due_date']) ?></td>
            <td><span class="badge b-<?= e($inv['currency']) ?>"><?= e($inv['currency']) ?></span></td>
            <td class="amt"><?= e(csym($inv['currency'])) ?><?= number_format((float)$inv['total_amount'],2) ?></td>
            <td>
              <div class="btn-group" style="justify-content:center">
                <a href="?page=invoice_view&id=<?= $inv['id'] ?>" class="btn btn-ghost btn-xs" title="View">👁</a>
                <a href="?page=invoice_edit&id=<?= $inv['id'] ?>" class="btn btn-ghost btn-xs" title="Edit">✏️</a>
                <button onclick="dupInv(<?= $inv['id'] ?>, '<?= e($inv['invoice_number']) ?>')"
                        class="btn btn-ghost btn-xs" title="Duplicate">⧉</button>
                <a href="?page=invoice_view&id=<?= $inv['id'] ?>" onclick="event.preventDefault();printInv(<?= $inv['id'] ?>)"
                   class="btn btn-ghost btn-xs" title="Print">🖨</a>
                <button onclick="delInv(<?= $inv['id'] ?>, '<?= e($inv['invoice_number']) ?>')"
                        class="btn btn-danger btn-xs" title="Delete">✕</button>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </div>
  </div>
</div><!-- /wrap -->

<?php elseif ($page === 'customers'): /* ─── CUSTOMERS ─── */ ?>
<div class="wrap">
  <div class="ph">
    <div>
      <div class="ph-title">Customers</div>
      <div class="ph-sub">Manage your customer database</div>
    </div>
    <button onclick="openCustModal()" class="btn btn-gold">+ Add Customer</button>
  </div>
  <div class="card">
    <div class="card-hd">
      <div class="card-hd-title">Customer List (<?= count($cust_page) ?>)</div>
    </div>
    <div class="tbl-wrap">
      <?php if (empty($cust_page)): ?>
        <div class="empty">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
            <path d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
          </svg>
          <h3>No customers yet</h3>
          <p>Add your first customer to get started.</p>
        </div>
      <?php else: ?>
      <table class="dtbl">
        <thead>
          <tr>
            <th>Company</th>
            <th>Contact Person</th>
            <th>Email</th>
            <th>Phone</th>
            <th style="text-align:center">Invoices</th>
            <th style="text-align:center">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($cust_page as $c): ?>
          <tr>
            <td>
              <div style="font-weight:700;font-size:13px"><?= e($c['company_name']) ?></div>
              <div style="font-size:11px;color:var(--muted);margin-top:2px"><?= e(strtok($c['address']??'',"\n")) ?></div>
            </td>
            <td><?= e($c['contact_person']) ?></td>
            <td><?= e($c['email']) ?></td>
            <td><?= e($c['phone']) ?></td>
            <td style="text-align:center">
              <span class="badge b-USD"><?= (int)$c['inv_count'] ?></span>
            </td>
            <td>
              <div class="btn-group" style="justify-content:center">
                <button onclick="editCust(<?= $c['id'] ?>, <?= htmlspecialchars(json_encode($c), ENT_QUOTES) ?>)"
                        class="btn btn-ghost btn-xs">✏️ Edit</button>
                <button onclick="delCust(<?= $c['id'] ?>, '<?= e($c['company_name']) ?>')"
                        class="btn btn-danger btn-xs">✕ Delete</button>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </div>
  </div>
</div><!-- /wrap -->

<?php elseif ($page === 'invoice_new' || $page === 'invoice_edit'): /* ─── INVOICE FORM ─── */ ?>
<div class="wrap">
  <div class="ph">
    <div>
      <div class="ph-title"><?= $page==='invoice_edit' ? 'Edit Invoice' : 'New Invoice' ?></div>
      <div class="ph-sub">
        <?= $page==='invoice_edit'
            ? 'Editing: ' . e($edit_inv['invoice_number'])
            : 'Invoice number will be generated automatically on save.' ?>
      </div>
    </div>
    <a href="?page=dashboard" class="btn btn-ghost">← Back</a>
  </div>

  <form method="POST" id="invForm">
    <?= csrf() ?>
    <input type="hidden" name="save_invoice" value="1">
    <input type="hidden" name="invoice_id"   value="<?= $page==='invoice_edit' ? (int)$edit_inv['id'] : 0 ?>">

    <!-- Row 1: Invoice Details + Customer -->
    <div class="frow fr2" style="margin-bottom:18px">

      <!-- Invoice Details -->
      <div class="card card-bd">
        <div class="sec-hd"><span class="ico">📄</span> Invoice Details</div>
        <?php if ($page === 'invoice_edit'): ?>
        <div class="fg">
          <label>Invoice Number</label>
          <input type="text" class="fc" value="<?= e($edit_inv['invoice_number']) ?>" readonly>
        </div>
        <?php endif; ?>
        <div class="frow fr2">
          <div class="fg">
            <label>Invoice Date</label>
            <input type="date" class="fc" name="invoice_date"
                   value="<?= e($page==='invoice_edit' ? $edit_inv['invoice_date'] : date('Y-m-d')) ?>" required>
          </div>
          <div class="fg">
            <label>Due Date</label>
            <input type="text" class="fc" name="due_date"
                   value="<?= e($page==='invoice_edit' ? $edit_inv['due_date'] : '30 days') ?>">
          </div>
        </div>
        <div class="frow fr2">
          <div class="fg">
            <label>Currency</label>
            <select class="fc" name="currency" id="currSel" onchange="updateCurrDisplay()">
              <?php foreach(['USD','MYR','EUR','GBP','SGD','CNY'] as $c):
                $sel = ($page==='invoice_edit' ? $edit_inv['currency'] : 'USD') === $c ? 'selected' : ''; ?>
              <option value="<?= $c ?>" <?= $sel ?>><?= $c ?> – <?= csym($c) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="fg">
            <label>Quantity Unit</label>
            <input type="text" class="fc" name="qty_unit"
                   placeholder="e.g. months, units, hours"
                   value="<?= e($page==='invoice_edit' ? $edit_inv['qty_unit'] : 'months') ?>">
          </div>
        </div>
      </div>

      <!-- Customer -->
      <div class="card card-bd">
        <div class="sec-hd"><span class="ico">👤</span> Bill To</div>
        <div class="fg">
          <label>Select Customer</label>
          <select class="fc" name="customer_id" id="custSel" onchange="loadCustInfo()">
            <option value="">— Select a customer —</option>
            <?php foreach ($cust_opts as $c):
              $sel = '';
              if ($page==='invoice_edit' && (int)$edit_inv['customer_id'] === (int)$c['id']) $sel='selected'; ?>
            <option value="<?= $c['id'] ?>" <?= $sel ?>
                    data-addr="<?= e($c['address']) ?>"
                    data-cp="<?= e($c['contact_person']) ?>">
              <?= e($c['company_name']) ?>
            </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div id="custInfo" style="background:#f8fafc;border-radius:6px;padding:10px 12px;
             font-size:12.5px;color:var(--muted);min-height:60px;line-height:1.6;
             border:1px solid var(--border)">
          <?php if ($page==='invoice_edit' && $edit_inv['customer_id']): ?>
            <?php $ec = array_filter($cust_opts, fn($x)=>(int)$x['id']===(int)$edit_inv['customer_id']);
                  $ec = $ec ? array_values($ec)[0] : null; ?>
            <?php if ($ec): ?>
              <strong><?= e($ec['company_name']) ?></strong><br>
              <?= nl2br(e($ec['address']??'')) ?>
              <?php if ($ec['contact_person']): ?><br>Attn: <?= e($ec['contact_person']) ?><?php endif; ?>
            <?php endif; ?>
          <?php else: ?>
            <span style="color:#aaa">Customer details will appear here…</span>
          <?php endif; ?>
        </div>
        <div style="margin-top:10px">
          <a href="?page=customers" class="btn btn-ghost btn-sm" target="_blank">+ Manage Customers</a>
        </div>
      </div>
    </div><!-- /fr2 -->

    <!-- Invoice Items -->
    <div class="card" style="margin-bottom:18px">
      <div class="card-hd">
        <div class="card-hd-title">📦 Invoice Items</div>
        <button type="button" onclick="addRow()" class="btn btn-gold btn-sm">+ Add Row</button>
      </div>
      <div class="card-bd" style="padding-bottom:0">
        <div class="items-wrap">
          <table class="itbl">
            <thead>
              <tr>
                <th class="col-item">Item / Name</th>
                <th class="col-desc">Description</th>
                <th class="col-price ar">Unit Price</th>
                <th class="col-qty ar">Quantity</th>
                <th class="col-total ar">Total</th>
                <th class="col-del"></th>
              </tr>
            </thead>
            <tbody id="itemsBody">
              <?php
              $rows_to_render = $page==='invoice_edit' ? $edit_items : [['item_name'=>'','description'=>'','unit_price'=>0,'quantity'=>1]];
              foreach ($rows_to_render as $idx => $row):
              ?>
              <tr class="item-row">
                <td class="col-item">
                  <input type="text" class="ii" name="iname[]"
                         value="<?= e($row['item_name'] ?? '') ?>" placeholder="Item name">
                </td>
                <td class="col-desc">
                  <textarea class="ii" name="idesc[]" rows="2"
                            placeholder="Description…"><?= e($row['description'] ?? '') ?></textarea>
                </td>
                <td class="col-price">
                  <input type="number" class="ii ar" name="iprice[]" step="0.0001" min="0"
                         value="<?= ($row['unit_price']??0) > 0 ? number_format((float)$row['unit_price'],4,'.','') : '' ?>"
                         placeholder="0.00" onchange="calcRow(this)" oninput="calcRow(this)">
                </td>
                <td class="col-qty">
                  <input type="number" class="ii ar" name="iqty[]" step="0.0001" min="0"
                         value="<?= ($row['quantity']??1) != 1 ? (float)$row['quantity'] : 1 ?>"
                         placeholder="1" onchange="calcRow(this)" oninput="calcRow(this)">
                </td>
                <td class="col-total">
                  <div class="itotal" data-total="<?= number_format((float)($row['total']??0),2,'.','') ?>">
                    <?php
                      $t = (float)($row['total'] ?? 0);
                      $curr_code = $page==='invoice_edit' ? $edit_inv['currency'] : 'USD';
                      echo $t > 0 ? csym($curr_code).number_format($t,2) : '—';
                    ?>
                  </div>
                </td>
                <td class="col-del">
                  <button type="button" class="del-row-btn" onclick="delRow(this)" title="Remove row">✕</button>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <!-- Grand Total -->
        <div class="grand-wrap">
          <div class="grand-box">
            <span class="grand-lbl">Grand Total</span>
            <div class="grand-val">
              <span class="grand-sym" id="grandSym"><?= csym($page==='invoice_edit' ? $edit_inv['currency'] : 'USD') ?></span>
              <span id="grandAmt">
                <?php
                  if ($page==='invoice_edit') {
                      echo number_format((float)$edit_inv['total_amount'],2);
                  } else { echo '0.00'; }
                ?>
              </span>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Remarks -->
    <div class="card card-bd" style="margin-bottom:18px">
      <div class="sec-hd"><span class="ico">📝</span> Remarks</div>
      <div class="fg" style="margin-bottom:0">
        <label>Remarks / Notes</label>
        <textarea class="fc" name="remarks" rows="4"
                  placeholder="Enter any additional notes or remarks for this invoice…"><?= e($page==='invoice_edit' ? $edit_inv['remarks'] : '') ?></textarea>
      </div>
    </div>

    <!-- Actions -->
    <div style="display:flex;gap:10px;justify-content:flex-end;flex-wrap:wrap">
      <a href="?page=dashboard" class="btn btn-ghost">Cancel</a>
      <button type="submit" name="save_invoice" class="btn btn-primary">
        💾 Save Invoice
      </button>
      <button type="submit" name="save_print" value="1" class="btn btn-gold">
        🖨 Save &amp; Print
      </button>
    </div>
  </form>
</div><!-- /wrap -->

<?php elseif ($page === 'invoice_view' && $view_inv): /* ─── INVOICE PRINT VIEW ─── */ ?>
<!-- Print Background & Toolbar -->
<div class="print-bg">
  <div class="print-bar">
    <a href="?page=dashboard" class="btn btn-ghost btn-sm">← Back</a>
    <a href="?page=invoice_edit&id=<?= $view_inv['id'] ?>" class="btn btn-ghost btn-sm">✏️ Edit</a>
    <span class="lbl">Invoice: <strong><?= e($view_inv['invoice_number']) ?></strong></span>
    <button onclick="printPDF()" class="btn btn-primary btn-sm">🖨 Print / Save as PDF (A4)</button>
  </div>

  <!-- ── THE A4 INVOICE PAGE ── -->
  <div class="inv-page">

    <!-- Row 1: Title + Logo -->
    <div class="inv-hdr">
      <div class="inv-title">Invoice</div>
      <div class="luqis-logo">
        <img src="https://yova.gamer.gd/invoice/luqis.png" alt="LUQIS PYD Services">
      </div>
    </div>

    <!-- Row 2: From section -->
    <div class="inv-from">
      <div class="inv-from-lbl">From:</div>
      <div class="inv-from-info">
        <?= e(CO_NAME) ?><br>
        <?= e(CO_ADDR1) ?><br>
        <?= e(CO_ADDR2) ?><br>
        <?= e(CO_ADDR3) ?><br>
        M: <?= e(CO_MOBILE) ?>
      </div>
    </div>

    <!-- Row 3: Bill To + Invoice Meta -->
    <div class="inv-meta-row">
      <div class="inv-bto">
        <div class="inv-bto-lbl">Bill To</div>
        <div class="inv-bto-info">
          <?php if ($view_inv['company_name']): ?>
            <strong><?= e($view_inv['company_name']) ?></strong><br>
            <?= nl2br(e($view_inv['address'] ?? '')) ?>
            <?php if ($view_inv['contact_person']): ?>
              <br>Attn: <?= e($view_inv['contact_person']) ?>
            <?php endif; ?>
          <?php else: ?>
            <em style="color:#aaa">No customer assigned</em>
          <?php endif; ?>
        </div>
      </div>
      <div class="inv-meta-tbl">
        <table>
          <tr>
            <td>Invoice #</td>
            <td><?= e($view_inv['invoice_number']) ?></td>
          </tr>
          <tr>
            <td>Invoice Date</td>
            <td><?= fdate($view_inv['invoice_date']) ?></td>
          </tr>
          <tr>
            <td>Due Date</td>
            <td><?= e($view_inv['due_date']) ?></td>
          </tr>
        </table>
      </div>
    </div>

    <!-- Divider -->
    <hr class="inv-hr">

    <!-- Items Table -->
    <?php
      $curr      = $view_inv['currency'];
      $csym_v    = csym($curr);
      $qty_u     = $view_inv['qty_unit'] ?: 'months';
    ?>
    <table class="inv-itbl">
      <thead>
        <tr>
          <th style="width:6%">Item</th>
          <th style="width:44%">Description</th>
          <th class="ar" style="width:17%">
            Unit Price<span class="th-sub">(<?= e($curr) ?>)</span>
          </th>
          <th class="ar" style="width:16%">
            Quantity<span class="th-sub">(<?= e($qty_u) ?>)</span>
          </th>
          <th class="ar" style="width:17%">
            Total<span class="th-sub">(<?= e($curr) ?>)</span>
          </th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($view_items)): ?>
          <tr><td colspan="5" style="padding:16px 8px;color:#aaa;text-align:center;font-style:italic">No items</td></tr>
        <?php else: ?>
          <?php foreach ($view_items as $idx => $item): ?>
          <tr>
            <td class="inum"><?= $idx + 1 ?></td>
            <td>
              <?php if ($item['item_name']): ?>
                <span class="iname"><?= e($item['item_name']) ?></span>
              <?php endif; ?>
              <?php if ($item['description']): ?>
                <span class="idesc"><?= nl2br(e($item['description'])) ?></span>
              <?php endif; ?>
            </td>
            <td class="ar">
              <?= $item['unit_price'] > 0 ? number_format((float)$item['unit_price'],2) : '' ?>
            </td>
            <td class="ar">
              <?= $item['quantity'] != 0 ? rtrim(rtrim(number_format((float)$item['quantity'],4),'0'),'.') : '' ?>
            </td>
            <td class="ar">
              <?= $item['total'] > 0 ? number_format((float)$item['total'],2) : '' ?>
            </td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>

    <!-- Spacer to push total down if few items -->
    <div class="inv-items-space"></div>

    <!-- Divider + Total -->
    <hr class="inv-hr">
    <div class="inv-total-row">
      <span class="inv-total-lbl">TOTAL</span>
      <span class="inv-total-amt">
        <?= e($csym_v) ?><?= number_format((float)$view_inv['total_amount'],2) ?>
      </span>
    </div>

    <!-- Remarks -->
    <div class="inv-remarks">
      <div class="inv-rmk-lbl">Remarks:</div>
      <div class="inv-rmk-box"><?= $view_inv['remarks'] ? e($view_inv['remarks']) : '' ?></div>
    </div>

    <!-- Payment Info -->
    <div class="inv-pay">
      <p>Payment is due within <?= e(PAY_TERMS) ?>. Please send all remittance advice to <?= e(PAY_EMAIL) ?></p>
      <p>Payment is to be made to:</p>
      <p><strong>Account No. (MYR): <?= e(PAY_ACCT) ?></strong></p>
      <p><strong>Bank: <?= e(PAY_BANK) ?> – <?= strtoupper(PAY_LOC) ?>.</strong></p>
      <p><strong>SWIFT: <?= e(PAY_SWIFT) ?></strong></p>
    </div>

    <!-- Good/Services -->
    <p style="font-size:8.5pt;margin:10px 0 4px">Good/Services received.</p>

    <!-- Signature Section -->
    <div class="inv-sigs">
      <div class="inv-sig">
        <div class="inv-sig-line"></div>
        <div class="inv-sig-lbl">Customer Stamp and Signature</div>
      </div>
      <div class="inv-sig" style="text-align:center">
        <div class="inv-sig-note">This is a computer-generated document. No signature is required.</div>
        <div class="inv-sig-line"></div>
        <div class="inv-sig-lbl" style="text-align:center">LUQIS representative</div>
      </div>
    </div>

    <!-- Footer -->
    <div class="inv-footer">
      <?= e(CO_FOOTER) ?>
    </div>

  </div><!-- /inv-page -->
</div><!-- /print-bg -->
<?php endif; /* end page routing */ ?>

<!-- ============================================================
     MODALS
     ============================================================ -->

<!-- Customer Add/Edit Modal -->
<div class="moverlay" id="custModal">
  <div class="modal">
    <div class="mhd">
      <div class="mhd-title" id="custModalTitle">Add Customer</div>
      <button class="mclose" onclick="closeModal('custModal')">✕</button>
    </div>
    <input type="hidden" id="custId">
    <div class="frow fr2">
      <div class="fg" style="grid-column:1/-1">
        <label>Company Name *</label>
        <input type="text" class="fc" id="mCompany" placeholder="Company name">
      </div>
    </div>
    <div class="fg">
      <label>Address</label>
      <textarea class="fc" id="mAddress" rows="3" placeholder="Full address…"></textarea>
    </div>
    <div class="frow fr2">
      <div class="fg">
        <label>Contact Person</label>
        <input type="text" class="fc" id="mContact" placeholder="Mr. / Ms. …">
      </div>
      <div class="fg">
        <label>Phone</label>
        <input type="text" class="fc" id="mPhone" placeholder="+60…">
      </div>
    </div>
    <div class="fg">
      <label>Email</label>
      <input type="email" class="fc" id="mEmail" placeholder="email@example.com">
    </div>
    <div class="mft">
      <button class="btn btn-ghost" onclick="closeModal('custModal')">Cancel</button>
      <button class="btn btn-primary" onclick="saveCustomer()">💾 Save Customer</button>
    </div>
  </div>
</div>

<!-- Delete Confirm Modal -->
<div class="moverlay" id="delModal">
  <div class="modal sm">
    <div class="mhd">
      <div class="mhd-title">Confirm Delete</div>
      <button class="mclose" onclick="closeModal('delModal')">✕</button>
    </div>
    <p style="font-size:13px;color:var(--muted);margin-bottom:8px" id="delMsg">
      Are you sure you want to delete this item? This action cannot be undone.
    </p>
    <div class="mft">
      <button class="btn btn-ghost" onclick="closeModal('delModal')">Cancel</button>
      <button class="btn btn-danger" id="delConfirmBtn">Delete</button>
    </div>
  </div>
</div>

<?php endif; /* end !is_setup */ ?>

<!-- Toast Container -->
<div class="toasts" id="toastWrap"></div>

<!-- ============================================================
     JAVASCRIPT
     ============================================================ -->
<script>
const CSRF = '<?= CSRF_TOK ?>';

// ── Toast ──────────────────────────────────────────────────────
function toast(msg, type='info') {
  const w   = document.getElementById('toastWrap');
  const el  = document.createElement('div');
  el.className = 'toast t-' + type;
  el.textContent = msg;
  w.appendChild(el);
  setTimeout(() => {
    el.classList.add('out');
    setTimeout(() => el.remove(), 400);
  }, 3000);
}

// ── Modal helpers ──────────────────────────────────────────────
function openModal(id)  { document.getElementById(id).classList.add('open'); }
function closeModal(id) { document.getElementById(id).classList.remove('open'); }

// Close on overlay click
document.querySelectorAll('.moverlay').forEach(el => {
  el.addEventListener('click', e => { if (e.target === el) el.classList.remove('open'); });
});

// ── AJAX helper ────────────────────────────────────────────────
async function ajax(params) {
  const fd = new FormData();
  fd.append('csrf', CSRF);
  Object.entries(params).forEach(([k,v]) => fd.append(k, v));
  const r = await fetch(location.pathname, { method:'POST', body:fd });
  return r.json();
}

// ── Customer Modal ─────────────────────────────────────────────
function openCustModal() {
  document.getElementById('custModalTitle').textContent = 'Add Customer';
  document.getElementById('custId').value      = '';
  document.getElementById('mCompany').value    = '';
  document.getElementById('mAddress').value    = '';
  document.getElementById('mContact').value    = '';
  document.getElementById('mPhone').value      = '';
  document.getElementById('mEmail').value      = '';
  openModal('custModal');
}

function editCust(id, data) {
  document.getElementById('custModalTitle').textContent = 'Edit Customer';
  document.getElementById('custId').value      = id;
  document.getElementById('mCompany').value    = data.company_name    || '';
  document.getElementById('mAddress').value    = data.address         || '';
  document.getElementById('mContact').value    = data.contact_person  || '';
  document.getElementById('mPhone').value      = data.phone           || '';
  document.getElementById('mEmail').value      = data.email           || '';
  openModal('custModal');
}

async function saveCustomer() {
  const name = document.getElementById('mCompany').value.trim();
  if (!name) { toast('Company name is required.','err'); return; }
  const res = await ajax({
    action: 'save_customer',
    id:             document.getElementById('custId').value,
    company_name:   name,
    address:        document.getElementById('mAddress').value,
    contact_person: document.getElementById('mContact').value,
    phone:          document.getElementById('mPhone').value,
    email:          document.getElementById('mEmail').value,
  });
  if (res.ok) {
    closeModal('custModal');
    toast('Customer saved!','ok');
    setTimeout(() => location.reload(), 600);
  } else {
    toast(res.msg || 'Error saving customer.','err');
  }
}

// ── Delete Customer ────────────────────────────────────────────
function delCust(id, name) {
  document.getElementById('delMsg').textContent =
    `Delete customer "${name}"? This cannot be undone.`;
  document.getElementById('delConfirmBtn').onclick = async () => {
    const res = await ajax({ action:'del_customer', id });
    closeModal('delModal');
    if (res.ok) { toast('Customer deleted.','ok'); setTimeout(()=>location.reload(),600); }
    else toast(res.msg || 'Delete failed.','err');
  };
  openModal('delModal');
}

// ── Delete Invoice ─────────────────────────────────────────────
function delInv(id, num) {
  document.getElementById('delMsg').textContent =
    `Delete invoice ${num}? All items will be removed permanently.`;
  document.getElementById('delConfirmBtn').onclick = async () => {
    const res = await ajax({ action:'del_invoice', id });
    closeModal('delModal');
    if (res.ok) { toast('Invoice deleted.','ok'); setTimeout(()=>location.reload(),600); }
    else toast(res.msg || 'Delete failed.','err');
  };
  openModal('delModal');
}

// ── Duplicate Invoice ──────────────────────────────────────────
async function dupInv(id, num) {
  toast('Duplicating invoice…','info');
  const res = await ajax({ action:'dup_invoice', id });
  if (res.ok) {
    toast(`Created: ${res.num}`, 'ok');
    setTimeout(() => location.reload(), 900);
  } else {
    toast(res.msg || 'Duplication failed.','err');
  }
}

// ── Print Invoice (open in new tab) ───────────────────────────
function printInv(id) {
  window.open('?page=invoice_view&id=' + id, '_blank');
}

// ── Print / Save as PDF (A4) ──────────────────────────────────
function printPDF() {
  // Brief delay so the browser paints first, then trigger print dialog
  // which lets users Save as PDF via the browser's built-in PDF printer
  setTimeout(() => window.print(), 80);
}

// ============================================================
// INVOICE FORM LOGIC
// ============================================================
(function() {
  const body = document.getElementById('itemsBody');
  if (!body) return; // not on invoice form

  // ── Add Row ────────────────────────────────────────────────
  window.addRow = function() {
    const idx  = body.querySelectorAll('.item-row').length;
    const row  = document.createElement('tr');
    row.className = 'item-row';
    row.innerHTML = `
      <td class="col-item">
        <input type="text" class="ii" name="iname[]" placeholder="Item name">
      </td>
      <td class="col-desc">
        <textarea class="ii" name="idesc[]" rows="2" placeholder="Description…"></textarea>
      </td>
      <td class="col-price">
        <input type="number" class="ii ar" name="iprice[]"
               step="0.0001" min="0" placeholder="0.00"
               onchange="calcRow(this)" oninput="calcRow(this)">
      </td>
      <td class="col-qty">
        <input type="number" class="ii ar" name="iqty[]"
               step="0.0001" min="0" value="1" placeholder="1"
               onchange="calcRow(this)" oninput="calcRow(this)">
      </td>
      <td class="col-total">
        <div class="itotal" data-total="0">—</div>
      </td>
      <td class="col-del">
        <button type="button" class="del-row-btn" onclick="delRow(this)" title="Remove">✕</button>
      </td>`;
    body.appendChild(row);
    row.querySelector('input[name="iname[]"]').focus();
  };

  // ── Delete Row ─────────────────────────────────────────────
  window.delRow = function(btn) {
    const row = btn.closest('.item-row');
    if (body.querySelectorAll('.item-row').length <= 1) {
      toast('At least one item row is required.','err'); return;
    }
    row.remove();
    calcGrand();
  };

  // ── Calc single row ────────────────────────────────────────
  window.calcRow = function(inp) {
    const row   = inp.closest('.item-row');
    const price = parseFloat(row.querySelector('input[name="iprice[]"]').value) || 0;
    const qty   = parseFloat(row.querySelector('input[name="iqty[]"]').value)   || 0;
    const total = Math.round(price * qty * 100) / 100;
    const tdiv  = row.querySelector('.itotal');
    const sym   = document.getElementById('grandSym')?.textContent || '';
    tdiv.textContent  = total > 0 ? sym + total.toFixed(2) : '—';
    tdiv.dataset.total = total;
    calcGrand();
  };

  // ── Calc grand total ───────────────────────────────────────
  function calcGrand() {
    let grand = 0;
    body.querySelectorAll('.itotal').forEach(d => {
      grand += parseFloat(d.dataset.total) || 0;
    });
    grand = Math.round(grand * 100) / 100;
    const amtEl = document.getElementById('grandAmt');
    if (amtEl) amtEl.textContent = grand.toFixed(2);
    // update all row totals display symbol
    updateRowSymbols();
  }

  // ── Update currency display ────────────────────────────────
  window.updateCurrDisplay = function() {
    const sel = document.getElementById('currSel');
    const code = sel?.value || 'USD';
    const syms = {'USD':'$','MYR':'RM','EUR':'€','GBP':'£','SGD':'S$','CNY':'¥'};
    const sym  = syms[code] || code;
    const gSym = document.getElementById('grandSym');
    if (gSym) gSym.textContent = sym;
    updateRowSymbols();
  };

  function updateRowSymbols() {
    const sel  = document.getElementById('currSel');
    const code = sel?.value || 'USD';
    const syms = {'USD':'$','MYR':'RM','EUR':'€','GBP':'£','SGD':'S$','CNY':'¥'};
    const sym  = syms[code] || code;
    body.querySelectorAll('.itotal').forEach(d => {
      const v = parseFloat(d.dataset.total) || 0;
      d.textContent = v > 0 ? sym + v.toFixed(2) : '—';
    });
  }

  // ── Customer info loader ───────────────────────────────────
  window.loadCustInfo = function() {
    const sel    = document.getElementById('custSel');
    const opt    = sel.options[sel.selectedIndex];
    const infoEl = document.getElementById('custInfo');
    if (!infoEl) return;
    if (!opt.value) {
      infoEl.innerHTML = '<span style="color:#aaa">Customer details will appear here…</span>';
      return;
    }
    const addr = opt.dataset.addr  || '';
    const cp   = opt.dataset.cp    || '';
    const name = opt.text.trim();
    infoEl.innerHTML =
      '<strong>' + esc(name) + '</strong><br>' +
      esc(addr).replace(/\n/g,'<br>') +
      (cp ? '<br>Attn: ' + esc(cp) : '');
  };

  function esc(s) {
    return String(s||'')
      .replace(/&/g,'&amp;')
      .replace(/</g,'&lt;')
      .replace(/>/g,'&gt;')
      .replace(/"/g,'&quot;');
  }

  // Initialise calculations for existing rows (edit mode)
  body.querySelectorAll('.item-row').forEach(row => {
    const price = parseFloat(row.querySelector('input[name="iprice[]"]')?.value) || 0;
    const qty   = parseFloat(row.querySelector('input[name="iqty[]"]')?.value)   || 0;
    const total = Math.round(price * qty * 100) / 100;
    const tdiv  = row.querySelector('.itotal');
    if (tdiv) {
      tdiv.dataset.total = total;
      if (parseFloat(tdiv.dataset.total) === 0) tdiv.textContent = '—';
    }
  });
  calcGrand();
  updateCurrDisplay();

})();
</script>
</body>
</html>

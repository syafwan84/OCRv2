<?php

/**
 * Front controller. Every request enters here:
 *   index.php?page=<page>[&action=<action>][&id=…]
 *
 * Query-string routing means the app runs on plain Apache, Nginx or the PHP
 * built-in server with no rewrite rules.
 */

declare(strict_types=1);

$config = require __DIR__ . '/../src/bootstrap.php';

use Registry\Actions;
use Registry\Audit;
use Registry\Auth;
use Registry\Csrf;
use Registry\Database;
use Registry\Flash;
use Registry\Metrics;
use Registry\PatientRepository;
use Registry\Support;
use Registry\View;

Auth::boot($config);

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');

$page   = (string) ($_GET['page'] ?? 'overview');
$action = (string) ($_GET['action'] ?? '');
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';

// ---------------------------------------------------------------- login/logout

if ($page === 'login') {
    if (Auth::check()) {
        header('Location: ' . Support::url('overview'));
        exit;
    }

    $error = null;
    if ($isPost) {
        Csrf::verify();
        $error = Auth::attempt(
            trim((string) ($_POST['username'] ?? '')),
            (string) ($_POST['password'] ?? '')
        );

        if ($error === null) {
            header('Location: ' . Support::url('overview'));
            exit;
        }
    }

    View::renderBare('auth/login', [
        'error'        => $error,
        'username'     => $_POST['username'] ?? '',
        // Only offer the demo credentials hint while the seeded demo users exist.
        'showDemoHint' => Database::value("SELECT COUNT(*) FROM users WHERE username IN ('clinician','viewer')") > 0,
    ]);
    exit;
}

if ($page === 'logout') {
    if ($isPost) {
        Csrf::verify();
        Audit::record('logout', 'user', Auth::user()['id'] ?? null);
        Auth::logout();
    }
    header('Location: ' . Support::url('login'));
    exit;
}

Auth::requireLogin();

// -------------------------------------------------------------------- filters

$filters = array_filter([
    'q'     => trim((string) ($_GET['q'] ?? '')),
    'year'  => trim((string) ($_GET['year'] ?? '')),
    'site'  => trim((string) ($_GET['site'] ?? '')),
    'stage' => trim((string) ($_GET['stage'] ?? '')),
    'sort'  => trim((string) ($_GET['sort'] ?? '')),
], 'strlen');

// Metrics only understand year/site/stage; the query and sort are list-only.
$metricFilters = array_diff_key($filters, ['q' => null, 'sort' => null]);

// --------------------------------------------------------------- POST actions

if ($isPost) {
    Csrf::verify();
    Auth::requireEdit();

    match ("{$page}:{$action}") {
        'patients:save'        => Actions::savePatient(),
        'patients:delete'      => Actions::deletePatient(),
        'detection:save'       => Actions::savePhase('detection'),
        'diagnosis:save'       => Actions::savePhase('diagnosis'),
        'staging:save'         => Actions::savePhase('staging'),
        'treatment:save'       => Actions::savePhase('treatment_plan'),
        'surgery:save'         => Actions::savePhase('surgery'),
        'adjuvant:save'        => Actions::savePhase('adjuvant'),
        'outcomes:save'        => Actions::savePhase('outcomes'),
        'rehab:save'           => Actions::saveRehab(),
        'survivorship:generate'=> Actions::generateFollowups(),
        'survivorship:save'    => Actions::saveFollowup(),
        'recurrence:add'       => Actions::addRecurrence(),
        'recurrence:delete'    => Actions::deleteRecurrence(),
        'users:save'           => Actions::saveUser(),
        'users:delete'         => Actions::deleteUser(),
        default                => (static function (): never {
            http_response_code(400);
            exit('400 — Unknown action.');
        })(),
    };
}

// ---------------------------------------------------------------- CSV export

if ($page === 'export') {
    Actions::exportCsv($metricFilters);
}

/**
 * Phase pages operate on one patient at a time. Resolve which, falling back to
 * the most recent record so the page is never empty on first visit.
 */
$resolvePatient = static function () use ($filters): ?array {
    $id = Support::intOrNull($_GET['patient_id'] ?? null);

    if ($id !== null) {
        return PatientRepository::findFull($id);
    }

    $first = Database::value('SELECT id FROM patients ORDER BY mrn DESC LIMIT 1');

    return $first === null ? null : PatientRepository::findFull((int) $first);
};

$shared = ['filters' => $filters, 'page' => $page];

// -------------------------------------------------------------------- routing

switch ($page) {
    case 'overview':
        View::render('overview', $shared + [
            'title'         => 'Overview Dashboard',
            'metricFilters' => $metricFilters,
        ]);
        break;

    case 'quality':
        View::render('quality', $shared + [
            'title'         => 'MSQH Quality Board',
            'metricFilters' => $metricFilters,
        ]);
        break;

    case 'patients':
        if ($action === 'new' || $action === 'edit') {
            Auth::requireEdit();
            $patient = $action === 'edit'
                ? PatientRepository::findFull((int) ($_GET['id'] ?? 0))
                : null;

            if ($action === 'edit' && $patient === null) {
                Flash::error('Patient not found.');
                header('Location: ' . Support::url('patients'));
                exit;
            }

            View::render('patients/form', $shared + [
                'title'   => $patient ? 'Edit Patient' : 'New Patient',
                'patient' => $patient,
            ]);
            break;
        }

        if ($action === 'show') {
            $patient = PatientRepository::findFull((int) ($_GET['id'] ?? 0));
            if ($patient === null) {
                Flash::error('Patient not found.');
                header('Location: ' . Support::url('patients'));
                exit;
            }

            View::render('patients/show', $shared + [
                'title'   => 'Patient ' . $patient['mrn'],
                'patient' => $patient,
            ]);
            break;
        }

        $pageNumber = max(1, (int) ($_GET['p'] ?? 1));
        [$rows, $total] = PatientRepository::search($filters, $pageNumber, 25);

        View::render('patients/index', $shared + [
            'title'      => 'Patient Registry',
            'rows'       => $rows,
            'total'      => $total,
            'pageNumber' => $pageNumber,
            'perPage'    => 25,
        ]);
        break;

    case 'detection':
    case 'diagnosis':
    case 'staging':
    case 'treatment':
    case 'surgery':
    case 'adjuvant':
    case 'rehab':
    case 'survivorship':
    case 'recurrence':
    case 'outcomes':
        View::render("phases/{$page}", $shared + [
            'title'         => ucfirst($page),
            'patient'       => $resolvePatient(),
            'patients'      => PatientRepository::pickerList(),
            'metricFilters' => $metricFilters,
        ]);
        break;

    case 'users':
        Auth::requireAdmin();
        View::render('admin/users', $shared + [
            'title' => 'User Accounts',
            'users' => Database::all('SELECT id, username, full_name, role, locked_until, created_at FROM users ORDER BY role, username'),
        ]);
        break;

    case 'audit':
        Auth::requireAdmin();
        View::render('admin/audit', $shared + [
            'title'   => 'Audit Trail',
            'entries' => Audit::recent(100),
        ]);
        break;

    default:
        http_response_code(404);
        View::render('errors/404', $shared + ['title' => 'Not Found']);
}

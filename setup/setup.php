<?php
/*
 * SlotNorth one-time DEMO setup.
 *
 * Put this file in the subdomain's folder, beside index.php (slotnorthapp/setup.php),
 * open https://your-subdomain/setup.php, type the database details and press the button.
 * It writes slotnorth/config/config.php, creates the tables and the sample clinic,
 * then deletes itself. It never touches a pilot or live installation.
 *
 * To update an older demo: extract the new ZIP over the old folders, put this file in the
 * same place and do the same. It keeps config.php and its keys, copies the new public files
 * here from slotnorth-public, adds the new tables and makes the sample clinic again.
 *
 * The syntax is kept old on purpose, so that an old PHP version gets a clear message.
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
@set_time_limit(180);
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');

$root = dirname(__DIR__) . '/slotnorth';
$configFile = $root . '/config/config.php';
$problems = array();
$done = array();
$finished = false;
$deleted = false;

function h($text)
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

function posted($name)
{
    return isset($_POST[$name]) && is_string($_POST[$name]) ? trim($_POST[$name]) : '';
}

function databaseProblem($error)
{
    $info = $error instanceof PDOException && is_array($error->errorInfo) ? $error->errorInfo : array();
    $number = isset($info[1]) ? (int) $info[1] : (int) $error->getCode();
    if ($number === 1045 || $number === 1698) {
        return 'The database user or password is not right. Use the full user name with its prefix, like account_user.';
    }
    if ($number === 1044 || $number === 1142) {
        return 'This user may not use this database. In cPanel, open "MySQL Databases", add the user to the database and tick "All Privileges".';
    }
    if ($number === 1049) {
        return 'There is no database with this name. Use the full name with its prefix, like account_slotnorth.';
    }
    if ($number === 2002 || $number === 2003 || $number === 2006) {
        return 'The database server does not answer at "localhost". Ask your host for the database host name.';
    }

    return 'The database refused a step (code ' . $number . ').';
}

function isKey($value)
{
    $raw = is_string($value) ? base64_decode($value, true) : false;

    return $raw !== false && strlen($raw) === 32;
}

/** Copies the public files of the release into this folder. Returns how many. */
function copyPublic($from, $to)
{
    $count = 0;
    foreach (scandir($from) as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }
        $source = $from . '/' . $name;
        $target = $to . '/' . $name;
        if (is_link($source)) {
            continue;
        }
        if (is_dir($source)) {
            if (!is_dir($target) && !@mkdir($target, 0755)) {
                throw new DomainException('The folder ' . $name . ' could not be made here. Copy everything from slotnorth-public into this folder in File Manager, then try again.');
            }
            $count += copyPublic($source, $target);
            continue;
        }
        $text = file_get_contents($source);
        if ($name === '.htaccess' && is_file($target)) {
            // cPanel keeps the chosen PHP version in this file. Without its lines, the site could go back to an old PHP.
            $old = (string) file_get_contents($target);
            if (strpos($text, 'BEGIN cPanel-generated') === false && preg_match_all('/^# php -- BEGIN cPanel-generated.*?^# php -- END cPanel-generated[^\n]*$/ms', $old, $blocks)) {
                $text = rtrim($text) . "\n\n" . implode("\n\n", $blocks[0]) . "\n";
            }
        }
        if ($text === false || @file_put_contents($target, $text) === false) {
            throw new DomainException($name . ' could not be copied here. Copy everything from slotnorth-public into this folder in File Manager, then try again.');
        }
        @chmod($target, 0644);
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($target, true);
        }
        $count++;
    }

    return $count;
}

// What the server needs, checked before any newer code is loaded.
if (version_compare(PHP_VERSION, '8.3.0', '<')) {
    $problems[] = 'This site runs PHP ' . PHP_VERSION . '. Choose PHP 8.4 for this subdomain in cPanel, "MultiPHP Manager".';
}
$missing = array();
foreach (array('pdo_mysql', 'sodium', 'mbstring', 'intl', 'openssl', 'curl', 'gd', 'zip', 'fileinfo') as $extension) {
    if (!extension_loaded($extension)) {
        $missing[] = $extension;
    }
}
if ($missing) {
    $problems[] = 'Turn on these PHP extensions in cPanel, "Select PHP Version": ' . implode(', ', $missing) . '.';
}
if (!is_file($root . '/bootstrap.php') || !is_file($root . '/vendor/autoload.php') || !is_file($root . '/config/config.example.php')) {
    $problems[] = 'The private folder was not found or is not complete. It must be here: ' . $root;
}
$ready = !$problems;
$existing = array();
if ($ready && is_file($configFile)) {
    try {
        $existing = require $configFile;
        if (!is_array($existing)) {
            $existing = array();
        }
    } catch (Throwable $error) {
        $existing = array(); // A typing mistake in the file: it is written again below.
    }
    $env = isset($existing['app']['env']) ? $existing['app']['env'] : 'demo';
    if ($env !== 'demo') {
        $problems[] = 'config.php is not in demo mode, so this file does nothing. Delete setup.php.';
        $ready = false;
    }
}

if ($ready && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = posted('db_name');
    $user = posted('db_user');
    $password = isset($_POST['db_password']) && is_string($_POST['db_password']) ? $_POST['db_password'] : '';
    $host = isset($_SERVER['HTTP_HOST']) ? strtolower($_SERVER['HTTP_HOST']) : '';
    if ($name === '' || $user === '' || $password === '') {
        $problems[] = 'Fill in all three boxes.';
    } elseif (preg_match('/^[A-Za-z0-9_$-]{1,64}$/D', $name) !== 1) {
        $problems[] = 'The database name may only hold letters, digits, _ and -.';
    } elseif (preg_match('/^[a-z0-9.-]+(:\d+)?$/D', $host) !== 1) {
        $problems[] = 'The web address could not be read. Open this page by its normal address.';
    }

    if (!$problems) {
        // Knowing working database details is the proof that this is the owner.
        $dbHost = !empty($existing['db']['host']) && is_string($existing['db']['host']) ? $existing['db']['host'] : 'localhost';
        try {
            $pdo = new PDO('mysql:host=' . $dbHost . ';dbname=' . $name . ';charset=utf8mb4', $user, $password, array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION));
            $pdo = null;
            $done[] = 'Connected to the database.';
        } catch (Throwable $error) {
            sleep(1);
            $problems[] = databaseProblem($error);
        }
        // Once an installation works, nobody may point it at another database.
        $old = isset($existing['db']) && is_array($existing['db']) ? $existing['db'] : array();
        if (!$problems && !empty($old['name']) && !empty($old['user']) && !empty($old['password']) && ($old['name'] !== $name || $old['user'] !== $user || $old['password'] !== $password)) {
            try {
                $check = new PDO('mysql:host=' . $dbHost . ';dbname=' . $old['name'], $old['user'], $old['password'], array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION));
                if ($check->query("SHOW TABLES LIKE 'clinics'")->fetch() !== false) {
                    $problems[] = 'SlotNorth is already set up with other database details. Delete setup.php, or type the details that are in config.php.';
                }
            } catch (Throwable $error) {
                $old = array(); // The old details never worked.
            }
        }
    }

    if (!$problems) {
        try {
            $config = array_replace_recursive(require $root . '/config/config.example.php', $existing);
            $config['app']['env'] = 'demo';
            $config['app']['url'] = 'https://' . $host;
            $seen = array();
            foreach (array('key', 'link_key', 'hash_key') as $which) {
                if (!isKey($config['app'][$which]) || in_array($config['app'][$which], $seen, true)) {
                    $config['app'][$which] = base64_encode(random_bytes(32));
                }
                $seen[] = $config['app'][$which];
            }
            $config['db'] = array('host' => $dbHost, 'name' => $name, 'user' => $user, 'password' => $password);
            foreach (array('host' => 'localhost', 'user' => 'demo', 'password' => 'not-used-in-demo', 'from' => 'demo@example.com') as $which => $value) {
                if (trim((string) $config['mail'][$which]) === '') {
                    $config['mail'][$which] = $value; // The demo sends no email.
                }
            }
            $text = "<?php\n\ndeclare(strict_types=1);\n\n// Written by setup.php. Permission must be 600. config.example.php explains each value.\n// Keep a copy of the three keys in a password manager.\n\nreturn " . var_export($config, true) . ";\n";
            $temporary = $configFile . '.new';
            if (@file_put_contents($temporary, $text) === false || !@chmod($temporary, 0600) || !@rename($temporary, $configFile)) {
                @unlink($temporary);
                throw new DomainException('config.php could not be written. In File Manager, set the permission of slotnorth/config to 755 and try again.');
            }
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($configFile, true);
            }
            $done[] = 'Wrote slotnorth/config/config.php with new keys where they were missing.';

            foreach (array('', '/logs', '/exports', '/logos', '/cache', '/sessions', '/backups') as $folder) {
                $path = $root . '/storage' . $folder;
                if (!is_dir($path) && !@mkdir($path, 0700, true)) {
                    throw new DomainException('The folder slotnorth/storage' . $folder . ' could not be made. Make it in File Manager and try again.');
                }
                @chmod($path, 0700);
                if (!is_writable($path)) {
                    throw new DomainException('PHP cannot write to slotnorth/storage' . $folder . '. Set its permission to 700 in File Manager.');
                }
            }
            $done[] = 'Checked the storage folders.';

            $release = dirname(__DIR__) . '/slotnorth-public';
            if (is_file($release . '/index.php') && realpath($release) !== realpath(__DIR__)) {
                $done[] = 'Copied ' . copyPublic($release, __DIR__) . ' public files from slotnorth-public to this folder.';
            }

            if (function_exists('opcache_invalidate')) {
                // The server may still remember the code of the older version.
                @opcache_invalidate($root . '/bootstrap.php', true);
                foreach (array('config', 'cron', 'database', 'lang', 'src', 'templates') as $folder) {
                    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $folder, FilesystemIterator::SKIP_DOTS)) as $file) {
                        if ($file->getExtension() === 'php') {
                            @opcache_invalidate($file->getPathname(), true);
                        }
                    }
                }
            }
            require $root . '/bootstrap.php';
            $app = new SlotNorth\Core\App(SlotNorth\Core\Config::fromArray($config), $root);
            $migrator = new SlotNorth\Core\Migrator($app->db(), $app->clock(), $root . '/database');
            $migrator->run();
            $done[] = 'Created the tables that were missing.';
            if (!$app->demo()->seed()) {
                $app->demo()->reset(); // An update adds new kinds of sample data, so the sample clinic is made again.
            }
            $done[] = 'Created the sample clinic, with 12 fictional patients. Version ' . SlotNorth\Core\App::VERSION . '.';
            $finished = true;
            $deleted = @unlink(__FILE__);
        } catch (DomainException $error) {
            $problems[] = $error->getMessage();
        } catch (PDOException $error) {
            $problems[] = databaseProblem($error);
        } catch (SlotNorth\Core\ConfigException $error) {
            $problems[] = $error->getMessage();
        } catch (RuntimeException $error) {
            $problems[] = strpos($error->getMessage(), 'schema_migrations') !== false
                ? 'This database already holds other tables. Create a new, empty database and use that one.'
                : 'Setup stopped (' . get_class($error) . ', ' . basename($error->getFile()) . ':' . $error->getLine() . ').';
        } catch (Throwable $error) {
            $problems[] = 'Setup stopped (' . get_class($error) . ', ' . basename($error->getFile()) . ':' . $error->getLine() . ').';
        }
    }
}

$php = '/opt/cpanel/ea-php84/root/usr/bin/php';
foreach (array(PHP_BINDIR . '/php', '/usr/local/bin/php') as $candidate) {
    if (@is_executable($candidate)) {
        $php = $candidate;
        break;
    }
}
$jobs = array('*/5 * * * *' => 'waitlist:tick', '2-59/5 * * * *' => 'messages:send', '*/15 * * * *' => 'reminders:queue', '0 8 * * *' => 'demo:reset');
?>
<!DOCTYPE html>
<html lang="en-CA">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>SlotNorth demo setup</title>
<style>
body { margin: 0; background: #F4F7F5; color: #17302B; font: 17px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
main { max-width: 640px; margin: 0 auto; padding: 32px 16px; }
h1 { font-size: 32px; line-height: 1.25; }
label { display: block; margin: 16px 0 4px; font-weight: 600; }
input { box-sizing: border-box; width: 100%; min-height: 48px; padding: 8px 12px; border: 1px solid #70827D; border-radius: 6px; font: inherit; }
button, .button { display: inline-block; min-height: 48px; margin-top: 24px; padding: 10px 24px; box-sizing: border-box; border: 0; border-radius: 6px; background: #0F6B5C; color: #fff; font: inherit; font-weight: 600; text-decoration: none; cursor: pointer; }
:focus-visible { outline: 3px solid #1D4F8C; outline-offset: 2px; }
.bad { padding: 12px 16px; border-left: 4px solid #A3261E; background: #FDECEA; color: #A3261E; }
.good { padding: 12px 16px; border-left: 4px solid #1E6B3A; background: #E8F5EC; color: #1E6B3A; }
small { color: #4F615C; font-size: 15px; }
pre { padding: 12px; overflow-x: auto; border: 1px solid #70827D; border-radius: 6px; background: #fff; font-size: 15px; }
</style>
</head>
<body>
<main>
<h1>SlotNorth demo setup</h1>
<?php if ($problems) { ?>
<div class="bad" role="alert"><strong>Setup is not finished.</strong><ul><?php foreach ($problems as $problem) { ?><li><?php echo h($problem); ?></li><?php } ?></ul></div>
<?php } ?>
<?php if ($finished) { ?>
<div class="good" role="status"><strong>The demo is ready.</strong><ul><?php foreach ($done as $step) { ?><li><?php echo h($step); ?></li><?php } ?></ul></div>
<?php if (!$deleted) { ?><p class="bad"><strong>Delete setup.php now</strong> in File Manager. It could not delete itself.</p><?php } else { ?><p>This setup file has deleted itself.</p><?php } ?>
<p><a class="button" href="/demo">Open the demo</a></p>
<h2>Last step: cron jobs</h2>
<p>In cPanel, "Cron Jobs", add these. Without them no messages, waitlist offers or nightly reset will run. Each line is the schedule, then the command.</p>
<?php foreach ($jobs as $when => $job) { ?><pre><?php echo h($when . ' ' . $php . ' ' . $root . '/cron/cli.php ' . $job . ' >/dev/null 2>&1'); ?></pre>
<?php } ?>
<?php } elseif ($ready) { ?>
<p>First create an empty database and a user in cPanel, "MySQL Database Wizard", with "All Privileges". Then type the details here.</p>
<p><strong>Updating?</strong> Use the same database. Its details are in slotnorth/config/config.php, under "db". The sample clinic starts again, and changes made in the demo are lost.</p>
<form method="post" autocomplete="off">
<label for="db_name">Database name</label>
<input id="db_name" name="db_name" required value="<?php echo h(posted('db_name')); ?>">
<small>The full name with its prefix, like account_slotnorth</small>
<label for="db_user">Database user</label>
<input id="db_user" name="db_user" required value="<?php echo h(posted('db_user')); ?>">
<small>The full name with its prefix, like account_user</small>
<label for="db_password">Database password</label>
<input id="db_password" name="db_password" type="password" required autocomplete="new-password">
<button type="submit">Create tables and sample data</button>
</form>
<p><small>It can take up to a minute. Press the button once.</small></p>
<?php } else { ?>
<p>Fix this, then reload the page.</p>
<?php } ?>
</main>
</body>
</html>

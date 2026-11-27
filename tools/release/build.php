<?php

/*
 * Builds the two release zips from the working tree, as the release
 * workflow does on a tag:
 *
 * - <out>/connectato.zip, the GitHub build, with the updater (src/Update);
 * - <out>/connectato-addons.zip, the Addons build, without it: Addons
 *   updates its modules itself and forbids a module downloading code or
 *   linking out (Features lists the updater only when its class exists).
 *
 * Each holds one folder `connectato/`: the shipped files (tracked and new
 * files, minus .gitattributes' export-ignore), config.xml written from the
 * main class, composer's autoloader without dev packages on an
 * authoritative classmap, and an index.php in every folder
 * (prestashop/autoindex, from tools/).
 *
 *   php tools/release/build.php [out]   (from the repository root; needs git and composer)
 */
require __DIR__ . '/Module.php';

/** Only in the GitHub build. */
const GITHUB_ONLY = [
    'src/Update/',
    'views/templates/admin/update.tpl',
    'translations/ro-RO/ModulesConnectatoUpdate.ro-RO.xlf',
];

/** Nothing of the updater in the Addons build: no address of our releases, no reference to its classes or strings. */
const ADDONS_FORBIDDEN = ['/api\.github\.com/i', '/github\.com\/connectato/i', '/Connectato\\\\PrestaShop\\\\Update\\\\/', '/Modules\.Connectato\.Update/'];

/** Features names the updater's class, to list it only when present. */
const ADDONS_ALLOWED = ['src/Support/Features.php' => '/Connectato\\\\PrestaShop\\\\Update\\\\/'];

$root = (string) getcwd();
$out = isset($argv[1]) ? rtrim($argv[1], '/') : 'build';

try {
    $version = ReleaseModule::version($root);
    $files = shippedFiles($root);
    $epoch = sourceDate($root);

    remove($out);
    foreach (['github' => 'connectato.zip', 'addons' => 'connectato-addons.zip'] as $build => $zip) {
        $tree = $out . '/' . $build . '/' . ReleaseModule::NAME;
        foreach ($files as $file) {
            if ($build === 'github' || !isGitHubOnly($file)) {
                copyFile($root . '/' . $file, $tree . '/' . $file);
            }
        }

        file_put_contents($tree . '/config.xml', ReleaseModule::configXml(ReleaseModule::metadata($tree)));
        run(['composer', 'install', '--no-dev', '--classmap-authoritative', '--no-interaction', '--no-progress', '--quiet', '--working-dir=' . $tree]);
        // Autoindex fills the folders under the one it is given: given the build's, it reaches the module's own root too.
        run([PHP_BINARY, $root . '/tools/vendor/bin/autoindex', 'prestashop:add:index', '--quiet', (string) realpath(dirname($tree))]);
        remove(dirname($tree) . '/index.php');

        if ($build === 'addons') {
            assertNoUpdater($tree);
        }

        archive($out . '/' . $build, $out . '/' . $zip, $epoch);
        echo $out, '/', $zip, ' (', $version, ")\n";
    }
} catch (RuntimeException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

/**
 * Tracked and new (not ignored) files that exist, minus those git archive
 * would leave out: export-ignore on the file or any folder above it.
 *
 * @return list<string>
 */
function shippedFiles($root)
{
    $files = array_values(array_filter(
        explode("\0", run(['git', '-C', $root, 'ls-files', '-z', '--cached', '--others', '--exclude-standard'])),
        static function ($file) use ($root) {
            return $file !== '' && is_file($root . '/' . $file) && !is_link($root . '/' . $file);
        }
    ));

    $paths = [];
    foreach ($files as $file) {
        for ($path = $file; $path !== '.' && $path !== ''; $path = dirname($path)) {
            $paths[$path] = true;
        }
    }

    $answer = explode("\0", run(['git', '-C', $root, 'check-attr', '-z', '--stdin', 'export-ignore'], implode("\0", array_keys($paths)) . "\0"));
    $ignored = [];
    for ($i = 0; $i + 2 < count($answer); $i += 3) {
        if ($answer[$i + 2] === 'set') {
            $ignored[$answer[$i]] = true;
        }
    }

    $shipped = array_values(array_filter($files, static function ($file) use ($ignored) {
        for ($path = $file; $path !== '.' && $path !== ''; $path = dirname($path)) {
            if (isset($ignored[$path])) {
                return false;
            }
        }

        return true;
    }));
    sort($shipped);

    return $shipped;
}

/**
 * The time every zip entry carries, so a build of the same commit is the
 * same zip: SOURCE_DATE_EPOCH, else the last commit's.
 *
 * @return int
 */
function sourceDate($root)
{
    $epoch = getenv('SOURCE_DATE_EPOCH');

    return is_string($epoch) && ctype_digit($epoch) ? (int) $epoch : (int) trim(run(['git', '-C', $root, 'log', '-1', '--format=%ct']));
}

function isGitHubOnly($file)
{
    foreach (GITHUB_ONLY as $path) {
        if ($file === $path || (substr($path, -1) === '/' && strpos($file, $path) === 0)) {
            return true;
        }
    }

    return false;
}

function assertNoUpdater($tree)
{
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tree, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        $relative = substr($file->getPathname(), strlen($tree) + 1);
        $content = (string) file_get_contents($file->getPathname());
        foreach (ADDONS_FORBIDDEN as $pattern) {
            if (preg_match($pattern, $content) === 1 && !(isset(ADDONS_ALLOWED[$relative]) && ADDONS_ALLOWED[$relative] === $pattern)) {
                throw new RuntimeException(sprintf('The Addons build still holds the updater: %s matches %s.', $relative, $pattern));
            }
        }
    }
}

/**
 * Zips the build's one folder, entries sorted, folders 0755 and files 0644,
 * every entry at the source date.
 */
function archive($from, $to, $epoch)
{
    $entries = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($iterator as $file) {
        $entries[substr($file->getPathname(), strlen($from) + 1) . ($file->isDir() ? '/' : '')] = $file->getPathname();
    }
    ksort($entries, SORT_STRING);

    $zip = new ZipArchive();
    if ($zip->open($to, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException(sprintf('%s cannot be written.', $to));
    }

    foreach ($entries as $name => $path) {
        $folder = substr($name, -1) === '/';
        $added = $folder ? $zip->addEmptyDir(rtrim($name, '/')) : $zip->addFile($path, $name);
        if (!$added) {
            throw new RuntimeException(sprintf('%s cannot be added to %s.', $name, $to));
        }
        $zip->setExternalAttributesName($name, ZipArchive::OPSYS_UNIX, ($folder ? 040755 : 0100644) << 16);
        $zip->setMtimeName($name, $epoch);
    }

    if (!$zip->close()) {
        throw new RuntimeException(sprintf('%s cannot be written.', $to));
    }
}

function copyFile($from, $to)
{
    if (!is_dir(dirname($to)) && !mkdir(dirname($to), 0755, true)) {
        throw new RuntimeException(sprintf('%s cannot be created.', dirname($to)));
    }

    if (!copy($from, $to)) {
        throw new RuntimeException(sprintf('%s cannot be copied.', $from));
    }
}

function remove($path)
{
    if (is_link($path) || is_file($path)) {
        unlink($path);

        return;
    }

    if (!is_dir($path)) {
        return;
    }

    foreach ((array) scandir($path) as $name) {
        if ($name !== '.' && $name !== '..') {
            remove($path . '/' . $name);
        }
    }
    rmdir($path);
}

/**
 * @param list<string> $command
 * @param string|null $input
 *
 * @return string its output
 */
function run(array $command, $input = null)
{
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException(sprintf('%s cannot be run.', $command[0]));
    }

    fwrite($pipes[0], (string) $input);
    fclose($pipes[0]);
    $output = (string) stream_get_contents($pipes[1]);
    $errors = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    if (proc_close($process) !== 0) {
        throw new RuntimeException(sprintf("%s failed:\n%s", implode(' ', $command), $errors));
    }

    return $output;
}

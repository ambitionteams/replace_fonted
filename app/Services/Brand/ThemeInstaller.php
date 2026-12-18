<?php

namespace App\Services\Brand;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use ParseError;
use ZipArchive;

/**
 * Installs a theme from a ZIP uploaded at /admin/themes into storage/app/themes/{slug}.
 *
 * Blade compiles to PHP, so a theme is code. Defence in depth, in this order:
 *  1. Archive: size, entry count, uncompressed total (zip bombs), no absolute/".."/backslash paths, no symlinks.
 *  2. Allow-list: theme.json, README/LICENSE, a root screenshot (png/jpg/webp), views/**\/*.blade.php,
 *     assets/*.css|woff2|png|jpg|webp. Nothing else (no .php, .js, .svg, .htaccess).
 *  3. Scope: views may not override admin/, invoices/ (GST documents), mail/, billing/ (payment pages) or vendor/.
 *  4. Blade: no PHP tags, @php, @inject, @use; every PHP expression ({{ }}, {!! !!}, @directive(...), :prop="...")
 *     is checked against a deny-list (shell, eval, files, network, DB and facades, superglobals, variable calls,
 *     string callables, object creation); app()/resolve() only for the public data services.
 *  5. The compiled Blade must parse (token_get_all TOKEN_PARSE: parsed, never executed).
 *  6. CSS: no javascript:, expression(), behavior, -moz-binding or remote @import. Images are sniffed by content.
 * The theme is installed inactive; staff preview it, then activate. Only trusted themes should be installed.
 */
class ThemeInstaller
{
    public const MAX_ZIP_BYTES = 5 * 1024 * 1024;

    public const MAX_TOTAL_BYTES = 20 * 1024 * 1024;

    public const MAX_ENTRIES = 400;

    /** View folders a theme may not override. */
    public const PROTECTED_VIEWS = ['admin/', 'invoices/', 'mail/', 'billing/', 'vendor/', 'errors/'];

    private const IMAGE_EXT = ['png', 'jpg', 'jpeg', 'webp'];

    private const ASSET_EXT = ['css', 'woff2', 'png', 'jpg', 'jpeg', 'webp'];

    /** Words that may not appear in a theme's PHP expressions at all (also blocks 'exec' passed as a callable). */
    private const DENY_WORDS = [
        'exec', 'system', 'passthru', 'shell_exec', 'proc_open', 'proc_close', 'popen', 'pcntl_exec', 'eval', 'assert',
        'create_function', 'call_user_func', 'call_user_func_array', 'forward_static_call', 'forward_static_call_array',
        'file_put_contents', 'file_get_contents', 'file', 'fopen', 'fwrite', 'fputs', 'readfile', 'fpassthru', 'unlink',
        'rmdir', 'mkdir', 'rename', 'copy', 'chmod', 'chown', 'symlink', 'tempnam', 'move_uploaded_file', 'glob',
        'scandir', 'opendir', 'fsockopen', 'pfsockopen', 'stream_socket_client', 'curl_init', 'curl_exec', 'mail',
        'base64_decode', 'gzinflate', 'gzuncompress', 'gzdecode', 'str_rot13', 'hex2bin', 'unserialize', 'extract',
        'parse_str', 'putenv', 'getenv', 'env', 'ini_set', 'ini_get', 'phpinfo', 'header', 'setcookie', 'dl',
        'include', 'include_once', 'require', 'require_once', 'iterator_apply', 'preg_replace_callback',
        'preg_replace_callback_array', 'ob_start', 'register_shutdown_function', 'register_tick_function',
        'set_error_handler', 'set_exception_handler', 'spl_autoload_register', 'constant', 'get_defined_vars',
        'dd', 'dump', 'info', 'logger', 'cache', 'session', 'cookie', 'storage_path', 'base_path', 'app_path',
        'database_path', 'encrypt', 'decrypt', 'bcrypt', 'dispatch', 'event', 'broadcast', 'macro', 'mixin',
        'goto', '__halt_compiler', 'reflectionfunction', 'reflectionclass', 'reflectionmethod', 'fromcallable',
    ];

    /** Patterns that may not appear in a theme's PHP expressions. */
    private const DENY_PATTERNS = [
        '/`/' => 'backtick shell execution',
        '/\$_[A-Z]+|\$GLOBALS|\$__\w+|\$\$|\$\{/' => 'superglobals, internal or variable variables',
        '/\$\w+\s*\(/' => 'calling a variable as a function',
        '/\)\s*\(/' => 'calling the result of an expression',
        '/\bnew\s+(?:class\b|\\\\?[A-Za-z_])/i' => 'creating objects',
        '/\\\\?App\\\\(?:Models|Http|Jobs|Console|Listeners|Providers)\\\\/i' => 'touching models or application internals',
        '/\b(?:DB|Schema|Storage|File|Artisan|Process|Http|Crypt|Hash|Mail|Queue|Bus|Event|Log|Cache|Config|Auth|Session|Cookie|Gate|Route|Request|Response|Redirect|View|Blade|URL|Password|RateLimiter|Notification|Broadcast)::/' => 'facades',
        '/->\s*(?:delete|forceDelete|update|save|saveQuietly|push|create|insert|truncate|destroy|fill|forceFill|increment|decrement|setAttribute|query|newQuery|getConnection|toSql|setRawAttributes|make|call|handle|dispatch|forget|put|flush|set|write|store|login|logout)\s*\(/i' => 'writing or calling into services',
        '/->\s*(?:map|each|filter|reject|pipe|pipeThrough|pipeInto|tap|when|unless|whenEmpty|whenNotEmpty|unlessEmpty|unlessNotEmpty|transform|flatMap|mapWithKeys|mapSpread|mapToGroups|mapToDictionary|mapInto|reduce|reduceSpread|sort|\w+Using)\s*\(\s*[\'"$]/i' => 'string or variable callables',
    ];

    /** Functions that take a callback: allowed only with an inline closure (fn / function), never a string or variable. */
    private const CALLBACK_FUNCS = [
        'array_map', 'array_filter', 'array_walk', 'array_walk_recursive', 'array_reduce', 'usort', 'uasort', 'uksort',
    ];

    /** Static calls allowed in expressions (pure helpers; SetupLinks only reads config: partner links on plan cards). */
    private const STATIC_ALLOW = '/^\\\\?(?:(?:Illuminate\\\\Support\\\\)?(?:Str|Number)|App\\\\Support\\\\SetupLinks)$/';

    /** Services a theme may resolve with app()/resolve(): the public data contracts. */
    private const SERVICE_ALLOW = '/^\\\\?App\\\\Services\\\\(?:Pricing\\\\PricingService|Brand\\\\BrandService|Brand\\\\ThemeManager)::class$/';

    public function __construct(private readonly ThemeManager $themes) {}

    /**
     * Validates and installs. Returns the installed slug.
     *
     * @throws ThemeValidationException with every problem found
     */
    public function install(string $zipPath, bool $replace = false): string
    {
        $files = $this->read($zipPath);
        $slug = $this->validate($files, $replace);

        $root = $this->themes->installRoot();
        $tmp = $root.'/.tmp-'.Str::random(12);
        File::ensureDirectoryExists($tmp);
        foreach ($files as $path => $bytes) {
            File::ensureDirectoryExists(dirname("$tmp/$path"));
            File::put("$tmp/$path", $bytes);
        }

        $this->remove($slug);
        File::moveDirectory($tmp, "$root/$slug");
        $this->publishAssets($slug);
        $this->themes->refresh();

        return $slug;
    }

    /** Deletes an installed (never a bundled) theme and its published assets. */
    public function uninstall(string $slug): void
    {
        $theme = $this->themes->find($slug);
        if (! $theme || $theme['source'] !== 'installed') {
            throw new ThemeValidationException(['Only themes installed from a ZIP can be deleted.']);
        }
        $this->remove($slug);
        $this->themes->refresh();
    }

    /** @return array<string, string> relative path => bytes */
    public function read(string $zipPath): array
    {
        if (! is_file($zipPath) || filesize($zipPath) > self::MAX_ZIP_BYTES) {
            throw new ThemeValidationException(['The ZIP must be at most 5 MB.']);
        }
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::RDONLY) !== true) {
            throw new ThemeValidationException(['This is not a readable ZIP file.']);
        }

        try {
            if ($zip->numFiles > self::MAX_ENTRIES) {
                throw new ThemeValidationException(['The ZIP has more than '.self::MAX_ENTRIES.' entries.']);
            }

            $errors = [];
            $entries = [];
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = (string) $stat['name'];
                if (str_contains($name, "\0") || str_contains($name, '\\') || str_starts_with($name, '/')
                    || preg_match('#(^|/)\.\.(/|$)#', $name) || preg_match('/^[A-Za-z]:/', $name)) {
                    $errors[] = "Unsafe path in the ZIP: {$this->show($name)}";

                    continue;
                }
                $zip->getExternalAttributesIndex($i, $os, $attr);
                if ($os === ZipArchive::OPSYS_UNIX && (($attr >> 16) & 0170000) === 0120000) {
                    $errors[] = "Symbolic links are not allowed: {$this->show($name)}";

                    continue;
                }
                if (str_ends_with($name, '/')) {
                    continue;
                }
                if (str_starts_with(basename($name), '.') || str_starts_with($name, '__MACOSX/')) {
                    continue; // OS junk (.DS_Store, resource forks) is skipped, not installed
                }
                $total += (int) $stat['size'];
                if ($total > self::MAX_TOTAL_BYTES) {
                    throw new ThemeValidationException(['The theme is larger than 20 MB uncompressed.']);
                }
                $entries[$name] = (string) $zip->getFromIndex($i);
            }
        } finally {
            $zip->close();
        }

        if ($errors) {
            throw new ThemeValidationException($errors);
        }

        return $this->stripWrapper($entries);
    }

    /**
     * Checks every file. Returns the theme slug.
     *
     * @param  array<string, string>  $files
     */
    public function validate(array $files, bool $replace = false): string
    {
        $errors = [];
        $manifest = isset($files['theme.json']) ? json_decode($files['theme.json'], true) : null;
        if (! is_array($manifest)) {
            throw new ThemeValidationException(['theme.json is missing at the top of the ZIP, or is not valid JSON.']);
        }

        $slug = (string) ($manifest['slug'] ?? '');
        if (! ThemeManager::validSlug($slug)) {
            $errors[] = 'theme.json needs a "slug": 2 to 40 lowercase letters, digits or hyphens (like "cloud-pro").';
        }
        if (! is_string($manifest['name'] ?? null) || trim($manifest['name']) === '' || mb_strlen($manifest['name']) > 60) {
            $errors[] = 'theme.json needs a "name" of at most 60 characters.';
        }
        foreach (['version', 'author', 'description', 'screenshot'] as $key) {
            if (isset($manifest[$key]) && (! is_string($manifest[$key]) || mb_strlen($manifest[$key]) > 300)) {
                $errors[] = "theme.json \"{$key}\" must be a short string.";
            }
        }
        if (isset($manifest['assets'])) {
            $errors[] = 'theme.json "assets" (Vite entries) is only for bundled themes; ship plain CSS in assets/ instead.';
        }
        if ($slug !== '' && ($existing = $this->themes->find($slug))) {
            if ($existing['source'] === 'bundled' || $slug === ThemeManager::DEFAULT) {
                $errors[] = "\"{$slug}\" is a built-in theme and cannot be replaced.";
            } elseif (! $replace) {
                $errors[] = "A theme called \"{$slug}\" is already installed. Tick \"Replace\" to upgrade it.";
            } elseif ($this->themes->active() === $slug) {
                $errors[] = "\"{$slug}\" is the active theme. Activate another theme before replacing it.";
            }
        }
        $screenshot = $manifest['screenshot'] ?? null;
        if (is_string($screenshot) && ! isset($files[$screenshot])) {
            $errors[] = "The screenshot \"{$this->show($screenshot)}\" named in theme.json is not in the ZIP.";
        }

        foreach ($files as $path => $bytes) {
            foreach ($this->checkFile($path, $bytes, $screenshot) as $problem) {
                $errors[] = "{$this->show($path)}: {$problem}";
            }
        }

        if ($errors) {
            throw new ThemeValidationException($errors);
        }

        return $slug;
    }

    /** @return list<string> problems with one file */
    private function checkFile(string $path, string $bytes, mixed $screenshot): array
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if ($path === 'theme.json' || preg_match('/^(README|LICENSE|CHANGELOG)(\.(md|txt))?$/i', $path)) {
            return [];
        }
        if ($path === $screenshot || (! str_contains($path, '/') && in_array($ext, self::IMAGE_EXT, true))) {
            return in_array($ext, self::IMAGE_EXT, true) ? $this->checkImage($bytes) : ['the screenshot must be PNG, JPG or WebP.'];
        }
        if (str_starts_with($path, 'views/')) {
            if (! str_ends_with($path, '.blade.php')) {
                return ['only .blade.php files are allowed in views/.'];
            }
            $view = substr($path, 6);
            foreach (self::PROTECTED_VIEWS as $protected) {
                if (str_starts_with($view, $protected)) {
                    return ["themes may not override {$protected} views (admin, GST invoices, mail, payments)."];
                }
            }

            return $this->checkBlade($bytes);
        }
        if (preg_match('#^assets/[A-Za-z0-9_.-]+$#', $path)) {
            if (! in_array($ext, self::ASSET_EXT, true)) {
                return ['assets/ may hold only CSS, WOFF2, PNG, JPG or WebP files.'];
            }

            return match ($ext) {
                'css' => $this->checkCss($bytes),
                'woff2' => str_starts_with($bytes, 'wOF2') ? [] : ['not a WOFF2 font.'],
                default => $this->checkImage($bytes),
            };
        }

        return ['files are allowed only as theme.json, a screenshot, views/**/*.blade.php or assets/* (flat).'];
    }

    /** @return list<string> */
    public function checkBlade(string $source): array
    {
        $problems = [];
        if (preg_match('/<\?(?!xml\b)/i', $source) || str_contains($source, '?>')) {
            $problems[] = 'raw PHP tags are not allowed.';
        }
        if (preg_match('/@(inject|use|livewire)\b/i', $source, $m)) {
            $problems[] = "the @{$m[1]} directive is not allowed.";
        }

        foreach ($this->expressions($source) as $expr) {
            foreach ($this->checkExpression($expr) as $problem) {
                $problems[] = $problem.' In: '.$this->show(Str::limit(trim($expr), 80));
            }
        }

        if (! $problems) {
            try {
                token_get_all(Blade::compileString($source), TOKEN_PARSE);
            } catch (ParseError $e) {
                $problems[] = 'the Blade template does not compile: '.$e->getMessage();
            }
        }

        return array_values(array_unique($problems));
    }

    /** @return list<string> */
    private function checkExpression(string $expr): array
    {
        $problems = [];
        $code = $this->withoutStrings($expr, $literals);
        $code = (string) preg_replace(['#/\*.*?\*/#s', '#//[^\n]*#', '/(?<![\w$])#[^\[\n][^\n]*/'], ' ', $code); // comments

        foreach (self::DENY_PATTERNS as $pattern => $what) {
            if (preg_match($pattern, $code)) {
                $problems[] = "Not allowed in a theme: {$what}.";
            }
        }

        // Denied names in the code (strings and variable names blanked out), or a string that is exactly one
        // ('exec' as a callable). $file is a variable, file() is not.
        $words = preg_split('/[^a-z0-9_]+/', strtolower((string) preg_replace('/\$\w+/', '$', $code)), -1, PREG_SPLIT_NO_EMPTY);
        foreach ($literals as $literal) {
            $word = strtolower(ltrim(trim($literal), '\\'));
            // Icon names and copy ('mail', 'copy', 'file', ...) are fine as text; callables to map() etc. are blocked above.
            if (! in_array($word, ['mail', 'copy', 'file', 'info', 'header', 'event', 'cache', 'session', 'cookie', 'constant', 'macro'], true)) {
                $words[] = $word;
            }
        }
        $denied = array_values(array_intersect(array_unique($words), self::DENY_WORDS));
        if (preg_match('/\barray_\w*u(?:diff|intersect)\w*/i', $code)) {
            $denied[] = 'callback array functions';
        }
        if ($denied) {
            $problems[] = 'Not allowed in a theme: '.implode(', ', $denied).'.';
        }

        // array_map() and friends only with an inline closure as the callback.
        if (preg_match_all('/\b('.implode('|', self::CALLBACK_FUNCS).')\s*\(/i', $code, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[0] as $i => [$match, $offset]) {
                if (! preg_match('/\b(?:fn|function)\s*\(/i', $this->balanced($code, $offset + strlen($match) - 1))) {
                    $problems[] = "Not allowed in a theme: {$m[1][$i][0]}() without an inline closure.";
                }
            }
        }

        // Static calls only on pure string/array/number helpers.
        if (preg_match_all('/([\\\\A-Za-z_][\\\\\w]*)::\s*([A-Za-z_]\w*)\s*\(/', $code, $m, PREG_SET_ORDER)) {
            foreach ($m as [, $class]) {
                if (! preg_match(self::STATIC_ALLOW, $class)) {
                    $problems[] = "Not allowed in a theme: static call on {$class}.";
                }
            }
        }

        // app()/resolve() only for the public data services.
        if (preg_match_all('/\b(?:app|resolve)\s*\(([^)]*)\)/i', $code, $m)) {
            foreach ($m[1] as $arg) {
                if (! preg_match(self::SERVICE_ALLOW, trim($arg))) {
                    $problems[] = 'Not allowed in a theme: app()/resolve() other than PricingService, BrandService or ThemeManager.';
                }
            }
        }

        return $problems;
    }

    /**
     * Every PHP expression in a Blade source: echoes, directive arguments and bound component props.
     *
     * @return list<string>
     */
    private function expressions(string $source): array
    {
        $source = preg_replace('/\{\{--.*?--\}\}/s', '', $source);
        $source = preg_replace('/@verbatim.*?@endverbatim/s', '', $source);
        $source = preg_replace('/@\{\{.*?\}\}/s', '', $source);

        $out = [];
        // @php ... @endphp blocks are checked like any expression (the inline @php(...) form is a directive below).
        preg_match_all('/@php\b(?!\s*\()(.*?)@endphp/s', $source, $blocks);
        array_push($out, ...$blocks[1]);
        preg_match_all('/\{!!(.*?)!!\}|\{\{(.*?)\}\}/s', $source, $m);
        foreach ($m[0] as $i => $_) {
            $out[] = $m[1][$i] !== '' ? $m[1][$i] : $m[2][$i];
        }

        // @directive( ... ) with balanced parentheses (quotes respected).
        if (preg_match_all('/@(\w+)\s*\(/', $source, $dm, PREG_OFFSET_CAPTURE)) {
            foreach ($dm[0] as [$match, $offset]) {
                $out[] = $this->balanced($source, $offset + strlen($match) - 1);
            }
        }

        // <x-component :prop="php"> and ::prop is escaped (JS), so only a single colon counts.
        if (preg_match_all('/<x[-:][^>]*>/s', $source, $tags)) {
            foreach ($tags[0] as $tag) {
                preg_match_all('/(?<![:\w]):[\w.-]+\s*=\s*("([^"]*)"|\'([^\']*)\')/', $tag, $props);
                foreach ($props[0] as $i => $_) {
                    $out[] = $props[2][$i] !== '' ? $props[2][$i] : $props[3][$i];
                }
            }
        }

        return $out;
    }

    private function balanced(string $s, int $open): string
    {
        $depth = 0;
        $quote = null;
        $len = strlen($s);
        for ($i = $open; $i < $len; $i++) {
            $c = $s[$i];
            if ($quote) {
                if ($c === '\\') {
                    $i++;
                } elseif ($c === $quote) {
                    $quote = null;
                }
            } elseif ($c === '"' || $c === "'") {
                $quote = $c;
            } elseif ($c === '(') {
                $depth++;
            } elseif ($c === ')' && --$depth === 0) {
                return substr($s, $open + 1, $i - $open - 1);
            }
        }

        return substr($s, $open + 1); // unbalanced: check everything that follows
    }

    /** Replaces string literals with '' and collects their contents. */
    private function withoutStrings(string $expr, ?array &$literals): string
    {
        $literals = [];

        return preg_replace_callback('/"((?:[^"\\\\]|\\\\.)*)"|\'((?:[^\'\\\\]|\\\\.)*)\'/s', function ($m) use (&$literals) {
            $literals[] = ($m[1] ?? '') !== '' ? $m[1] : ($m[2] ?? '');

            return "''";
        }, $expr) ?? $expr;
    }

    /** @return list<string> */
    private function checkCss(string $css): array
    {
        $problems = [];
        if (preg_match('/javascript\s*:|expression\s*\(|behavior\s*:|-moz-binding|<\/?script|<\?/i', $css)) {
            $problems[] = 'CSS may not contain scripts, expression(), behavior or -moz-binding.';
        }
        if (preg_match('/@import\s+(url\()?\s*[\'"]?\s*(https?:)?\/\//i', $css)) {
            $problems[] = 'CSS may not @import from other sites (self-host fonts in assets/).';
        }

        return $problems;
    }

    /** @return list<string> */
    private function checkImage(string $bytes): array
    {
        $info = @getimagesizefromstring($bytes);

        return $info && in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true) ? [] : ['not a valid PNG, JPG or WebP image.'];
    }

    /** A ZIP made by zipping the theme folder has one wrapper directory; drop it. */
    private function stripWrapper(array $entries): array
    {
        if (isset($entries['theme.json']) || ! $entries) {
            return $entries;
        }
        $first = explode('/', (string) array_key_first($entries))[0];
        foreach (array_keys($entries) as $name) {
            if (! str_starts_with($name, $first.'/')) {
                return $entries;
            }
        }
        $stripped = [];
        foreach ($entries as $name => $bytes) {
            $stripped[substr($name, strlen($first) + 1)] = $bytes;
        }

        return $stripped;
    }

    private function publishAssets(string $slug): void
    {
        $from = $this->themes->installRoot()."/{$slug}/assets";
        if (is_dir($from)) {
            File::copyDirectory($from, public_path("themes/{$slug}"));
        }
    }

    private function remove(string $slug): void
    {
        if (! ThemeManager::validSlug($slug)) {
            return;
        }
        File::deleteDirectory($this->themes->installRoot()."/{$slug}");
        File::deleteDirectory(public_path("themes/{$slug}"));
    }

    private function show(string $value): string
    {
        return Str::limit((string) preg_replace('/[^\x20-\x7E]/', '?', $value), 120);
    }
}

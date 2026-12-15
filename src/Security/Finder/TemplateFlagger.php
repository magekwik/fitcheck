<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Security\Finder;

use Magekwik\FitCheck\Security\AuthLevel;
use Magekwik\FitCheck\Security\EntryPoint;
use Magekwik\FitCheck\Security\Inventory\Module;
use Magekwik\FitCheck\Security\Origin;
use Magekwik\FitCheck\Security\Xml;
use Magekwik\FitCheck\Support\Json;

/**
 * Storefront templates (view/frontend and view/base) of custom and private modules, read as PHP
 * tokens, never run. Rules from data/security/flag-rules.json:
 *
 *   debug_output      a debug print call, unless every layout block that renders the template
 *                     (or a parent block) has an ifconfig, or the template checks developer mode
 *   unescaped_output  to review: a value printed right after a quote with no escaping, or JSON
 *                     made without JSON_HEX_TAG printed into an executable <script>
 *   form_key_in_page  to review: getFormKey() printed inside a <script>
 *
 * A template is listed (type "template") only when it has a flag.
 */
final class TemplateFlagger implements FinderInterface
{
    private const AREAS = ['frontend', 'base'];

    public function find(MapContext $context): array
    {
        $gates = $this->layoutGates($context);
        $out = [];
        foreach ($context->modules() as $module) {
            if (!Origin::isAudited($module->origin) || $module->path === null || $module->name === null) {
                continue;
            }
            foreach (self::AREAS as $area) {
                $dir = $module->path . '/view/' . $area . '/templates';
                foreach ($context->files->find($dir, '.phtml', 10) as $file) {
                    $id = $module->name . '::' . ltrim(substr($file, strlen(trim($dir, '/'))), '/');
                    $entry = $this->check($context, $module, $id, $file, $gates[strtolower($id)] ?? []);
                    if ($entry !== null) {
                        $out[] = $entry;
                    }
                }
            }
        }

        return $out;
    }

    /**
     * @param list<bool> $gates one per layout block that renders the template: true when it or a parent has an ifconfig
     */
    private function check(MapContext $context, Module $module, string $id, string $file, array $gates): ?EntryPoint
    {
        $code = $context->files->read($file);
        if ($code === null || !str_contains($code, '<?')) {
            return null;
        }
        $tokens = @token_get_all($code);
        $echoes = self::echoes($tokens);
        $php = self::phpCode($tokens);
        $flags = [];
        $extra = [];

        $debug = $context->rule('debug_output');
        $debugLines = self::debugCalls($tokens, array_map('strtolower', Json::stringList($debug['template_calls'] ?? null)));
        $gatedByLayout = $gates !== [] && !in_array(false, $gates, true);
        if ($debugLines !== [] && !$gatedByLayout && !PatternFlagger::gated($debug, $code)) {
            $flags[] = 'debug_output';
            $extra['debug_lines'] = $debugLines;
        }

        $rule = $context->rule('unescaped_output');
        $unescaped = [];
        $formKey = [];
        foreach ($echoes as $echo) {
            $expr = $echo['expr'];
            if ($echo['script'] !== null && stripos($expr, 'getFormKey(') !== false) {
                $formKey[] = $echo['line'];
            }
            $value = self::assignedValue($expr, $php);
            if (self::matches((string) Json::string($rule['escaped'] ?? null), $value) || self::flagsHexTag($value, $php) || self::safeValue($rule, $value)) {
                continue;
            }
            // A JavaScript string: escapeJs() is the only safe way in. HTML attributes are left to
            // the coding standard, as helpers there are too varied to judge.
            $quoted = $echo['script'] === 'code' && ($echo['before'] === '"' || $echo['before'] === "'");
            if ($quoted && !self::matches((string) Json::string($rule['safe_calls'] ?? null), $value) && preg_match('/^\s*[\'"]/', $value) !== 1) {
                $unescaped[] = ['line' => $echo['line'], 'text' => sprintf('%d: %s', $echo['line'], self::short($expr))];
            } elseif ($echo['script'] === 'code' && $this->unsafeJson($context, $rule, $value, $php)) {
                $unescaped[] = ['line' => $echo['line'], 'text' => sprintf('%d: %s', $echo['line'], self::short($expr))];
            }
        }
        if ($unescaped !== []) {
            $flags[] = 'unescaped_output';
            $extra['unescaped'] = array_column($unescaped, 'text');
        }
        if ($formKey !== []) {
            $flags[] = 'form_key_in_page';
            $extra['form_key_lines'] = $formKey;
        }
        $lines = [...$debugLines, ...array_column($unescaped, 'line'), ...$formKey];
        if ($flags === [] || $lines === []) {
            return null;
        }

        return new EntryPoint(EntryPoint::TEMPLATE, $id, null, AuthLevel::ANONYMOUS, 'rendered on storefront pages', $module->label(), $module->origin, null, null, $file, min($lines), true, null, $flags, $extra);
    }

    /**
     * True when the printed value is JSON made unsafely: json_encode() without JSON_HEX_TAG or the
     * plain serializer, in the template or in a project method it calls (two calls deep).
     *
     * @param array<string, mixed> $rule
     */
    private function unsafeJson(MapContext $context, array $rule, string $value, string $php): bool
    {
        $unsafe = (string) Json::string($rule['json_unsafe'] ?? null);
        if (self::matches($unsafe, $value)) {
            return true;
        }
        if (preg_match('/\$(\w+)\s*->\s*(\w+)\s*\(/', $value, $call) !== 1 || (stripos($call[2], (string) Json::string($rule['json_names'] ?? null)) === false && strcasecmp($call[2], 'serialize') !== 0)) {
            return false;
        }
        $class = self::declaredType($call[1], $php);
        $info = $class === null ? null : $context->classes->get($class);
        if ($info === null) {
            return false;
        }
        $source = (new StaticFlagger())->reachedSource($context, $info, $call[2], 2);

        return !self::matches((string) Json::string($rule['escaped'] ?? null), $source) && self::matches($unsafe, $source);
    }

    /**
     * The class of a template variable from its "@var Class $name" doc comment, resolved with the
     * template's use statements.
     */
    private static function declaredType(string $variable, string $php): ?string
    {
        if (preg_match('/@var\s+\\\\?([\w\\\\]+)\s+\$' . preg_quote($variable, '/') . '\b/', $php, $m) !== 1) {
            return null;
        }
        $type = $m[1];
        $first = explode('\\', $type)[0];
        if (preg_match('/^\s*use\s+\\\\?([\w\\\\]+\\\\' . preg_quote($first, '/') . ')\s*;/mi', $php, $use) === 1) {
            return $use[1] . substr($type, strlen($first));
        }
        if (preg_match('/^\s*use\s+\\\\?([\w\\\\]+)\s+as\s+' . preg_quote($first, '/') . '\s*;/mi', $php, $use) === 1) {
            return $use[1] . substr($type, strlen($first));
        }

        return $type;
    }

    /**
     * A constant, a ternary between literals, or json_encode() of one of those: nothing a visitor
     * can change. A value inside json_encode() that is a URL, an ID or a yes/no call is safe too.
     *
     * @param array<string, mixed> $rule
     */
    private static function safeValue(array $rule, string $value): bool
    {
        $value = trim($value);
        foreach (Json::stringList($rule['safe_values'] ?? null) as $pattern) {
            if (preg_match('~' . $pattern . '~', $value) === 1) {
                return true;
            }
        }
        if (preg_match('/^json_encode\s*\((.*)\)$/s', $value, $inner) === 1 && preg_match('/^\s*\$\w+(->\w+\([^()]*\))+\s*$/', $inner[1]) === 1) {
            return self::matches((string) Json::string($rule['safe_calls'] ?? null), $inner[1]);
        }

        return false;
    }

    /** json_encode() with its flags in a variable that the template sets with JSON_HEX_TAG. */
    private static function flagsHexTag(string $value, string $php): bool
    {
        if (preg_match('/json_encode\s*\(.*,\s*\$(\w+)\s*\)\s*$/s', $value, $m) !== 1) {
            return false;
        }

        return preg_match('/\$' . $m[1] . '\s*=(?!=)[^;]*JSON_HEX_TAG/', $php) === 1;
    }

    /** A plain "$var" is replaced by what the template last assigned to it; anything else is returned as is. */
    private static function assignedValue(string $expr, string $php): string
    {
        if (preg_match('/^\s*\$(\w+)\s*$/', $expr, $m) !== 1 || preg_match_all('/\$' . $m[1] . '\s*=(?!=)\s*([^;]+);/', $php, $all) < 1) {
            return $expr;
        }

        return (string) end($all[1]);
    }

    /**
     * Every echo with its line, the character just before it in the HTML, and whether it sits in
     * an executable script ("code"), a data script ("data", such as text/x-magento-init) or neither.
     *
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     *
     * @return list<array{line: int, expr: string, before: string, script: ?string}>
     */
    private static function echoes(array $tokens): array
    {
        $html = '';
        $out = [];
        $count = count($tokens);
        for ($i = 0; $i < $count; ++$i) {
            $token = $tokens[$i];
            if (is_array($token) && $token[0] === T_INLINE_HTML) {
                $html .= $token[1];
                continue;
            }
            $isEcho = is_array($token) && in_array($token[0], [T_OPEN_TAG_WITH_ECHO, T_ECHO, T_PRINT], true);
            if (!$isEcho) {
                continue;
            }
            $line = $token[2];
            $expr = '';
            for (++$i; $i < $count; ++$i) {
                $next = $tokens[$i];
                if ($next === ';' || (is_array($next) && $next[0] === T_CLOSE_TAG)) {
                    break;
                }
                if (is_array($next) && in_array($next[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }
                $expr .= is_array($next) ? $next[1] : $next;
            }
            $out[] = ['line' => $line, 'expr' => trim($expr), 'before' => substr($html, -1), 'script' => self::scriptContext($html)];
            $html .= 'X';
        }

        return $out;
    }

    private static function scriptContext(string $html): ?string
    {
        $lower = strtolower($html);
        $open = strrpos($lower, '<script');
        if ($open === false) {
            return null;
        }
        $close = strrpos($lower, '</script');
        if ($close !== false && $close > $open) {
            return null;
        }
        $end = strpos($lower, '>', $open);
        if ($end === false) {
            return null;
        }
        $tag = substr($lower, $open, $end - $open);
        if (preg_match('/\btype\s*=\s*["\']?([^"\'\s>]+)/', $tag, $type) === 1 && !in_array($type[1], ['text/javascript', 'module', 'application/javascript'], true)) {
            return 'data';
        }

        return 'code';
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     * @param list<string> $calls lower-cased
     *
     * @return list<int>
     */
    private static function debugCalls(array $tokens, array $calls): array
    {
        $out = [];
        $count = count($tokens);
        for ($i = 0; $i < $count; ++$i) {
            $token = $tokens[$i];
            if (!is_array($token) || $token[0] !== T_STRING || !in_array(strtolower($token[1]), $calls, true)) {
                continue;
            }
            $prev = self::neighbour($tokens, $i, -1);
            $next = self::neighbour($tokens, $i, 1);
            if ($next === '(' && !(is_array($prev) && in_array($prev[0], [T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NULLSAFE_OBJECT_OPERATOR], true))) {
                $out[] = $token[2];
            }
        }

        return $out;
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     *
     * @return array{0: int, 1: string, 2: int}|string|null
     */
    private static function neighbour(array $tokens, int $i, int $step): array|string|null
    {
        for ($j = $i + $step; isset($tokens[$j]); $j += $step) {
            if (!is_array($tokens[$j]) || !in_array($tokens[$j][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                return $tokens[$j];
            }
        }

        return null;
    }

    /**
     * The template's PHP code, with doc comments (they hold the @var types) but no HTML.
     *
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     */
    private static function phpCode(array $tokens): string
    {
        $out = '';
        foreach ($tokens as $token) {
            if (is_array($token) && $token[0] === T_INLINE_HTML) {
                $out .= "\n";
                continue;
            }
            $out .= is_array($token) ? $token[1] : $token;
        }

        return $out;
    }

    /**
     * Layout blocks that render a template, by template ID (lower-cased): true for each one where
     * the block or a parent has an ifconfig. A template ID without a module takes the layout's.
     *
     * @return array<string, list<bool>>
     */
    private function layoutGates(MapContext $context): array
    {
        $out = [];
        foreach ($context->modules() as $module) {
            if (!Origin::isAudited($module->origin) || $module->path === null) {
                continue;
            }
            foreach (self::AREAS as $area) {
                foreach ($context->files->find($module->path . '/view/' . $area . '/layout', '.xml', 4) as $file) {
                    $doc = Xml::load($context->files->read($file));
                    if ($doc === null) {
                        continue;
                    }
                    foreach (['block', 'referenceBlock'] as $tag) {
                        foreach (Xml::all($doc, $tag) as $block) {
                            $template = Xml::attr($block, 'template');
                            if ($template === null) {
                                continue;
                            }
                            if (!str_contains($template, '::') && $module->name !== null) {
                                $template = $module->name . '::' . $template;
                            }
                            $out[strtolower($template)][] = self::hasIfconfig($block);
                        }
                    }
                }
            }
        }

        return $out;
    }

    private static function hasIfconfig(\DOMElement $block): bool
    {
        for ($node = $block; $node instanceof \DOMElement; $node = $node->parentNode) {
            if ($node->hasAttribute('ifconfig')) {
                return true;
            }
        }

        return false;
    }

    private static function short(string $expr): string
    {
        $expr = trim((string) preg_replace('/\s+/', ' ', $expr));

        return strlen($expr) > 100 ? substr($expr, 0, 97) . '...' : $expr;
    }

    private static function matches(string $pattern, string $subject): bool
    {
        return $pattern !== '' && preg_match('~' . $pattern . '~i', $subject) === 1;
    }
}

<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Security\Finder;

use Magekwik\FitCheck\Security\AuthLevel;
use Magekwik\FitCheck\Security\EntryPoint;
use Magekwik\FitCheck\Security\Inventory\Module;
use Magekwik\FitCheck\Security\Origin;
use Magekwik\FitCheck\Security\Xml;
use Magekwik\FitCheck\Support\Json;
use PhpParser\Node;
use PhpParser\NodeFinder;

/**
 * Rules from data/security/flag-rules.json that look at settings and shared code rather than at a
 * route's handler. Added after the held-out miss analysis of 15 December 2026:
 *
 *   debug_output         a plugin on page output or on the request cycle shows debug or error detail,
 *                        in a module with no developer-mode check (or one ORed with something else)
 *   trusts_forwarded_ip  X-Forwarded-For trusted as the visitor IP (module di.xml or code)
 *   acl_fail_open        an admin permission helper that allows the action when the resource is empty
 *
 * Settings and helpers are listed as entries of type "code" only when flagged. Runs after the
 * route and plugin finders.
 */
final class PatternFlagger implements FinderInterface
{
    /** @var array<string, string> module label => source of its PHP files */
    private array $moduleSource = [];

    public function find(MapContext $context): array
    {
        $this->moduleSource = [];
        foreach ($context->entries as $entry) {
            if ($entry->type === EntryPoint::PLUGIN && Origin::isAudited($entry->origin) && $entry->resolved && $entry->handlerClass !== null) {
                $this->debugPlugin($context, $entry);
            }
        }
        $out = $this->domRebuild($context);
        foreach ($context->modules() as $module) {
            if (!Origin::isAudited($module->origin) || $module->path === null) {
                continue;
            }
            array_push($out, ...$this->forwardedIpSetting($context, $module));
            array_push($out, ...$this->forwardedIpCode($context, $module));
            array_push($out, ...$this->aclFailOpen($context, $module));
        }

        return $out;
    }

    private function debugPlugin(MapContext $context, EntryPoint $entry): void
    {
        $label = Json::string($context->rule('output_hooks')['route'] ?? null) ?? 'page output';
        if (!str_starts_with($entry->route, $label . ':')) {
            return;
        }
        $rule = $context->rule('debug_output');
        $info = $context->classes->get((string) $entry->handlerClass);
        if ($info === null) {
            return;
        }
        $names = (string) Json::string($rule['class_names'] ?? null);
        $source = (new StaticFlagger())->reachedSource($context, $info, (string) $entry->handlerMethod, 3);
        $debug = ($names !== '' && $info->refersTo('~' . $names . '~i'))
            || self::matches((string) Json::string($rule['evidence'] ?? null), $source);
        if (!$debug || self::gated($rule, $this->sourceOf($context, $entry->module))) {
            return;
        }
        $entry->flag('debug_output');
    }

    /**
     * Methods in a module with a page output plugin that read DOM attribute values (entities
     * already decoded) and write them back into HTML by string concatenation with no escaping.
     *
     * @return list<EntryPoint>
     */
    private function domRebuild(MapContext $context): array
    {
        $label = Json::string($context->rule('output_hooks')['route'] ?? null) ?? 'page output';
        $rule = $context->rule('unescaped_output');
        $read = (string) Json::string($rule['dom_rebuild'] ?? null);
        $concat = (string) Json::string($rule['dom_concat'] ?? null);
        $escaped = (string) Json::string($rule['escaped'] ?? null);
        $modules = [];
        foreach ($context->entries as $entry) {
            if ($entry->type === EntryPoint::PLUGIN && Origin::isAudited($entry->origin) && str_starts_with($entry->route, $label . ':')) {
                $modules[$entry->module] = true;
            }
        }
        $out = [];
        foreach ($context->modules() as $module) {
            if (!isset($modules[$module->label()]) || $module->path === null) {
                continue;
            }
            foreach ($this->phpFiles($context, $module) as $file) {
                $code = (string) $context->files->read($file);
                if (!self::matches($read, $code) || !self::matches($concat, $code)) {
                    continue;
                }
                foreach ($context->classes->parseFile($file) as $class) {
                    foreach ($class->methods as $method) {
                        $body = self::lines($code, $method);
                        if (self::matches($read, $body) && self::matches($concat, $body) && !self::matches($escaped, $body) && stripos($body, 'htmlspecialchars') === false) {
                            $entry = $this->code($module, sprintf('%s::%s()', $class->name, $method->name->toString()), AuthLevel::ANONYMOUS, 'rewrites page HTML for every visitor (the module has a page output plugin)', $class->name, $method->name->toString(), $file, $method->getStartLine());
                            $entry->flag('unescaped_output');
                            $out[] = $entry;
                        }
                    }
                }
            }
        }

        return $out;
    }

    /**
     * True when the module checks developer mode somewhere and never ORs that check with
     * something else. Module-wide: a fix often sits in a separate plugin on the debug tool's own
     * "is active" switch.
     *
     * @param array<string, mixed> $rule
     */
    public static function gated(array $rule, string $source): bool
    {
        return self::matches((string) Json::string($rule['gate'] ?? null), $source)
            && !self::matches((string) Json::string($rule['gate_bypass'] ?? null), $source);
    }

    /** @return list<EntryPoint> */
    private function forwardedIpSetting(MapContext $context, Module $module): array
    {
        $header = (string) Json::string($context->rule('trusts_forwarded_ip')['header'] ?? null);
        $out = [];
        foreach (['', 'frontend/', 'adminhtml/', 'webapi_rest/', 'graphql/'] as $area) {
            $file = $module->path . '/etc/' . $area . 'di.xml';
            $doc = Xml::load($context->files->read($file));
            if ($doc === null) {
                continue;
            }
            foreach (Xml::all($doc, 'type') as $type) {
                if (strcasecmp((string) Xml::className(Xml::attr($type, 'name')), 'Magento\\Framework\\HTTP\\PhpEnvironment\\RemoteAddress') !== 0) {
                    continue;
                }
                foreach (Xml::all($type, 'argument') as $argument) {
                    if (Xml::attr($argument, 'name') !== 'alternativeHeaders' || !self::matches($header, $argument->textContent)) {
                        continue;
                    }
                    $entry = $this->code($module, sprintf('di.xml: RemoteAddress trusts %s', trim((string) preg_replace('/\s+/', ' ', $argument->textContent))), AuthLevel::ANONYMOUS, 'every request: the visitor sends this header', null, null, $file, $argument->getLineNo());
                    $entry->flag('trusts_forwarded_ip');
                    $entry->extra['area'] = $area === '' ? 'global' : rtrim($area, '/');
                    $out[] = $entry;
                }
            }
        }

        return $out;
    }

    /** @return list<EntryPoint> */
    private function forwardedIpCode(MapContext $context, Module $module): array
    {
        $rule = $context->rule('trusts_forwarded_ip');
        $read = (string) Json::string($rule['read'] ?? null);
        $out = [];
        foreach ($this->phpFiles($context, $module) as $file) {
            $code = (string) $context->files->read($file);
            if (!self::matches($read, $code)) {
                continue;
            }
            foreach ($context->classes->parseFile($file) as $class) {
                foreach ($class->methods as $method) {
                    $body = self::lines($code, $method);
                    if (!self::matches($read, $body) || self::matches((string) Json::string($rule['proxy_evidence'] ?? null), $class->source($code))) {
                        continue;
                    }
                    $entry = $this->code($module, sprintf('%s::%s()', $class->name, $method->name->toString()), AuthLevel::ANONYMOUS, 'reads a header the visitor sends', $class->name, $method->name->toString(), $file, $method->getStartLine());
                    $entry->flag('trusts_forwarded_ip');
                    $out[] = $entry;
                }
            }
        }

        return $out;
    }

    /**
     * Methods that call $this->...->isAllowed() and, before that, return true from an if() on an
     * empty value: an action with no resource configured is allowed for every admin role.
     *
     * @return list<EntryPoint>
     */
    private function aclFailOpen(MapContext $context, Module $module): array
    {
        $calls = array_map('strtolower', Json::stringList($context->rule('acl_fail_open')['authorization_calls'] ?? null));
        $out = [];
        foreach ($this->phpFiles($context, $module) as $file) {
            $code = (string) $context->files->read($file);
            if (stripos($code, 'isAllowed') === false || stripos($code, 'return true') === false) {
                continue;
            }
            foreach ($context->classes->parseFile($file) as $class) {
                foreach ($class->methods as $method) {
                    if ($method->name->toLowerString() === '_isallowed' || !self::failsOpen($method, $calls)) {
                        continue;
                    }
                    $entry = $this->code($module, sprintf('%s::%s()', $class->name, $method->name->toString()), AuthLevel::ADMIN, 'admin permission check', $class->name, $method->name->toString(), $file, $method->getStartLine());
                    $entry->flag('acl_fail_open');
                    $out[] = $entry;
                }
            }
        }

        return $out;
    }

    /**
     * @param list<string> $calls lower-cased
     */
    private static function failsOpen(Node\Stmt\ClassMethod $method, array $calls): bool
    {
        $finder = new NodeFinder();
        // Only the method's own body counts. A callback inside it, such as an array_filter over
        // blocks that keeps the ones with no resource, narrows a list after the request was checked.
        $nested = $finder->find($method->stmts ?? [], static fn(Node $n): bool => $n instanceof Node\Expr\Closure || $n instanceof Node\Expr\ArrowFunction);
        $own = static function (Node $n) use ($nested): bool {
            foreach ($nested as $fn) {
                if ($n->getStartFilePos() >= $fn->getStartFilePos() && $n->getEndFilePos() <= $fn->getEndFilePos()) {
                    return false;
                }
            }

            return true;
        };
        $check = $finder->findFirst($method->stmts ?? [], static fn(Node $n): bool => $own($n) && $n instanceof Node\Expr\MethodCall
            && $n->name instanceof Node\Identifier && in_array($n->name->toLowerString(), $calls, true)
            && $n->var instanceof Node\Expr\PropertyFetch && $n->var->name instanceof Node\Identifier
            && stripos($n->var->name->toString(), 'authoriz') !== false);
        if (!$check instanceof Node\Expr\MethodCall) {
            return false;
        }
        foreach ($finder->findInstanceOf($method->stmts ?? [], Node\Stmt\If_::class) as $if) {
            if (!$own($if) || $if->getStartLine() >= $check->getStartLine() || !self::testsEmpty($if->cond)) {
                continue;
            }
            foreach ($if->stmts as $stmt) {
                if ($stmt instanceof Node\Stmt\Return_ && $stmt->expr instanceof Node\Expr\ConstFetch && $stmt->expr->name->toLowerString() === 'true') {
                    return true;
                }
            }
        }

        return false;
    }

    /** "$x === ''", "empty($x)", "!$x", "$x === null", "is_null($x)" and the same with the operands swapped. */
    private static function testsEmpty(Node\Expr $cond): bool
    {
        if ($cond instanceof Node\Expr\Empty_ || $cond instanceof Node\Expr\BooleanNot) {
            return true;
        }
        if ($cond instanceof Node\Expr\FuncCall && $cond->name instanceof Node\Name && $cond->name->toLowerString() === 'is_null') {
            return true;
        }
        if ($cond instanceof Node\Expr\BinaryOp\Identical || $cond instanceof Node\Expr\BinaryOp\Equal) {
            foreach ([$cond->left, $cond->right] as $side) {
                if (($side instanceof Node\Scalar\String_ && $side->value === '') || ($side instanceof Node\Expr\ConstFetch && $side->name->toLowerString() === 'null')) {
                    return true;
                }
            }
        }
        if ($cond instanceof Node\Expr\BinaryOp\BooleanOr) {
            return self::testsEmpty($cond->left) || self::testsEmpty($cond->right);
        }

        return false;
    }

    private function code(Module $module, string $route, string $auth, string $basis, ?string $class, ?string $method, string $file, int $line): EntryPoint
    {
        return new EntryPoint(EntryPoint::CODE, $route, null, $auth, $basis, $module->label(), $module->origin, $class, $method, $file, $line, true);
    }

    /** @return list<string> PHP files of the module, without tests */
    private function phpFiles(MapContext $context, Module $module): array
    {
        return array_values(array_filter(
            $context->files->find((string) $module->path, '.php', 10),
            static fn(string $f): bool => preg_match('#/(Test|Tests|tests|dev)/#', $f) !== 1,
        ));
    }

    private function sourceOf(MapContext $context, string $label): string
    {
        if (isset($this->moduleSource[$label])) {
            return $this->moduleSource[$label];
        }
        $source = '';
        foreach ($context->modules() as $module) {
            if ($module->label() === $label && $module->path !== null) {
                foreach ($this->phpFiles($context, $module) as $file) {
                    $source .= "\n" . $context->files->read($file);
                }
            }
        }

        return $this->moduleSource[$label] = $source;
    }

    private static function lines(string $source, Node $node): string
    {
        return implode("\n", array_slice(explode("\n", $source), $node->getStartLine() - 1, $node->getEndLine() - $node->getStartLine() + 1));
    }

    private static function matches(string $pattern, string $subject): bool
    {
        return $pattern !== '' && preg_match('~' . $pattern . '~i', $subject) === 1;
    }
}

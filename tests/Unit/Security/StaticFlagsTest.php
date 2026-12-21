<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Security;

use Magekwik\FitCheck\Security\AuthLevel;
use Magekwik\FitCheck\Security\EntryPoint;
use Magekwik\FitCheck\Security\MapBuilder;
use Magekwik\FitCheck\Security\Report\MapMarkdown;
use Magekwik\FitCheck\Security\SurfaceMap;
use PHPUnit\Framework\TestCase;

/**
 * Static flags from data/security/flag-rules.json, added after the real-world benchmark. The
 * fixture store has Flag_Bad with each pattern and Flag_Good with the guarded version of each.
 */
final class StaticFlagsTest extends TestCase
{
    private const STORE = __DIR__ . '/../../fixtures/security/store-flags';

    private static ?SurfaceMap $map = null;

    private static function entry(string $type, string $route): EntryPoint
    {
        self::$map ??= (new MapBuilder())->build(self::STORE);
        foreach (self::$map->entries as $entry) {
            if ($entry->type === $type && $entry->route === $route) {
                return $entry;
            }
        }
        self::fail(sprintf('No %s entry for %s', $type, $route));
    }

    public function testStateChangeOnGetWithoutAFormKey(): void
    {
        $bad = self::entry(EntryPoint::CONTROLLER, '/flagbad/newsletter/unsubscribe');
        self::assertSame(['state_change_on_get'], $bad->flags);
        self::assertSame(['deleteById'], $bad->extra['state_change_calls']);
        self::assertSame([], self::entry(EntryPoint::CONTROLLER, '/flaggood/newsletter/unsubscribe')->flags, 'A form key check clears it.');
    }

    public function testAdminStateChangeOnGetIsItsOwnFlag(): void
    {
        self::assertSame(['admin_state_change_on_get'], self::entry(EntryPoint::ADMIN_CONTROLLER, '/admin/flagbadadmin/item/delete')->flags);
        self::assertSame([], self::entry(EntryPoint::ADMIN_CONTROLLER, '/admin/flaggoodadmin/item/delete')->flags, 'POST only clears it.');
    }

    public function testAccessCheckOffByDefault(): void
    {
        $bad = self::entry(EntryPoint::CONTROLLER, '/flagbad/metrics/index');
        self::assertSame(['auth_off_by_default'], $bad->flags);
        self::assertSame('flag_bad/security/enable_token', $bad->extra['setting']);
        self::assertNull($bad->extra['setting_default']);
        self::assertSame([], self::entry(EntryPoint::CONTROLLER, '/flaggood/metrics/index')->flags, 'A default of 1 in etc/config.xml clears it.');
        self::assertNotContains('auth_off_by_default', self::entry(EntryPoint::CONTROLLER, '/flaggood/hook/receive')->flags, 'The setting switches the whole action off, not just the check.');
    }

    public function testAnonymousReadsWithNoVisibilityFilter(): void
    {
        self::assertTrue(self::entry(EntryPoint::REST, '/rest/V1/flagbad/items/:id')->has('unfiltered_read'));
        self::assertTrue(self::entry(EntryPoint::GRAPHQL, 'query flagBadItems')->has('unfiltered_read'));
        self::assertSame([], self::entry(EntryPoint::REST, '/rest/V1/flaggood/items/:id')->flags, 'An is_active filter clears it.');
        self::assertSame([], self::entry(EntryPoint::GRAPHQL, 'query flagGoodItems')->flags, 'The filter is found through the repository the resolver calls.');
        self::assertSame([], self::entry(EntryPoint::GRAPHQL, 'query flagGoodPages')->flags, 'A filter on PageInterface::IS_ACTIVE clears it (Yireo AdditionalEndpointsGraphQl 1.0.0).');
        self::assertSame([], self::entry(EntryPoint::GRAPHQL, 'query flagGoodProduct')->flags, 'Refusing a product whose getStatus() is not enabled clears it.');
    }

    public function testPlatformVersionDisclosure(): void
    {
        self::assertSame(['discloses_platform'], self::entry(EntryPoint::REST, '/rest/V1/flagbad/info')->flags);
        self::assertSame([], self::entry(EntryPoint::REST, '/rest/V1/flaggood/info')->flags);
    }

    public function testPluginsOnPageOutputAreAnonymousEntryPoints(): void
    {
        $plugin = self::entry(EntryPoint::PLUGIN, 'page output: Magento\Framework\View\LayoutInterface::getOutput()');
        self::assertSame(AuthLevel::ANONYMOUS, $plugin->auth);
        self::assertSame('Flag\Bad\Plugin\RewriteImages', $plugin->handlerClass);
        self::assertSame('afterGetOutput', $plugin->handlerMethod);
    }

    public function testGraphQlResolversGuardedByAHelperThatThrows(): void
    {
        $good = self::entry(EntryPoint::GRAPHQL, 'mutation flagGoodDeleteItem');
        self::assertSame(AuthLevel::ADMIN, $good->auth);
        self::assertStringContainsString('Flag\Good\Model\Resolver\Guard::assertAllowed()', $good->authBasis);
        self::assertSame(AuthLevel::ANONYMOUS, self::entry(EntryPoint::GRAPHQL, 'mutation flagBadDeleteItem')->auth, 'A helper that only returns false is not a guard.');
    }

    public function testTlsChecksSwitchedOffOnThePath(): void
    {
        self::assertSame(['tls_verify_off'], self::entry(EntryPoint::CONTROLLER, '/flagbad/remote/fetch')->flags, 'Set in the constructor, which counts as on the path.');
        self::assertSame([], self::entry(EntryPoint::CONTROLLER, '/flaggood/remote/fetch')->flags);
    }

    public function testRequestBodyForwardedWithoutASignature(): void
    {
        self::assertSame(['forwards_request'], self::entry(EntryPoint::CONTROLLER, '/flagbad/status/relay')->flags);
        self::assertSame([], self::entry(EntryPoint::CONTROLLER, '/flaggood/status/relay')->flags, 'An HMAC check on the way clears it.');
    }

    public function testFilePathFromAUrlWithoutAFolderCheck(): void
    {
        $route = 'page output: Magento\Framework\View\Element\Template::toHtml()';
        $flagged = [];
        self::$map ??= (new MapBuilder())->build(self::STORE);
        foreach (self::$map->entries as $entry) {
            if ($entry->type === EntryPoint::PLUGIN && $entry->route === $route) {
                $flagged[$entry->module] = $entry->flags;
            }
        }
        self::assertSame(['Flag_Bad' => ['path_from_url'], 'Flag_Good' => []], $flagged, 'A realpath() check clears it.');
    }

    public function testPrivateRecordLoadedByRequestIdWithoutAnOwnerCheck(): void
    {
        self::assertSame(['no_owner_check'], self::entry(EntryPoint::CONTROLLER, '/flagbad/order/view')->flags);
        self::assertSame([], self::entry(EntryPoint::CONTROLLER, '/flaggood/order/view')->flags, 'Comparing the customer ID clears it.');
        self::assertSame([], self::entry(EntryPoint::CONTROLLER, '/flaggood/order/mine')->flags, 'Comparing two customer ID variables clears it (Elgentos ServerSideAnalytics 2.0.8).');
    }

    /** From the real-store noise check: IDs from the session, the token or scoped to the customer. */
    public function testOwnerBoundIdsAreNotFlagged(): void
    {
        self::assertSame([], self::entry(EntryPoint::CONTROLLER, '/flaggood/order/last')->flags, 'The order ID comes from the checkout session.');
        self::assertSame([], self::entry(EntryPoint::CONTROLLER, '/flaggood/card/select')->flags, 'The lookup also passes the customer ID.');
        self::assertSame(['customer_bound'], self::entry(EntryPoint::REST, '/rest/V1/flaggood/mine/cards')->flags, 'webapi.xml forces customerId from the token.');
        $bad = self::entry(EntryPoint::REST, '/rest/V1/flagbad/customers/:customerId/cards');
        self::assertSame(['no_owner_check'], $bad->flags);
        self::assertSame('->customerRepository->getById($customerId)', $bad->extra['owner_lookup']);
    }

    /** On real stores these ran to 188 per store and buried the rest, so they sit below the main list. */
    public function testGetStateChangesAreListedToReviewNotWorthALook(): void
    {
        self::$map ??= (new MapBuilder())->build(self::STORE);
        $markdown = (new MapMarkdown())->render(self::$map);
        $worth = substr($markdown, (int) strpos($markdown, '### Worth a look'), (int) strpos($markdown, '<details><summary>To review') - (int) strpos($markdown, '### Worth a look'));
        self::assertStringContainsString('owner check', $worth);
        self::assertStringNotContainsString('form key', $worth);
        self::assertStringContainsString('<details><summary>To review: actions that change data on a GET request</summary>', $markdown);
        self::assertStringContainsString('1 storefront action with no form key check: `GET /flagbad/newsletter/unsubscribe`', $markdown);
    }

    /**
     * @return array<string, list<string>> module => flags of entries of the type and route
     */
    private static function byModule(string $type, string $route): array
    {
        self::$map ??= (new MapBuilder())->build(self::STORE);
        $out = [];
        foreach (self::$map->entries as $entry) {
            if ($entry->type === $type && $entry->route === $route) {
                $out[$entry->module] = $entry->flags;
            }
        }

        return $out;
    }

    /** From the held-out miss analysis: Whoops showed its error page to everyone when a setting was on. */
    public function testDebugOutputWithoutADeveloperModeCheck(): void
    {
        $plugin = self::byModule(EntryPoint::PLUGIN, 'page output: Magento\Framework\App\Http::catchException()');
        self::assertSame(['Flag_Bad' => ['debug_output'], 'Flag_Good' => []], $plugin, 'Developer mode ORed with a setting is no gate; ANDed it is.');
        self::assertSame(3, self::entry(EntryPoint::PLUGIN, 'page output: Magento\Framework\App\Http::catchException()')->extra['since_rules']);

        $template = self::entry(EntryPoint::TEMPLATE, 'Flag_Bad::debug.phtml');
        self::assertSame(['debug_output'], $template->flags);
        self::assertSame([2], $template->extra['debug_lines']);
        self::assertSame([], self::byModule(EntryPoint::TEMPLATE, 'Flag_Good::debug.phtml'), 'An ifconfig on the layout block clears it, and an unflagged template is not listed.');
    }

    /** From the held-out miss analysis: SalesBlock2ByIp made core RemoteAddress trust X-Forwarded-For. */
    public function testForwardedForTrustedAsTheVisitorIp(): void
    {
        $setting = self::entry(EntryPoint::CODE, 'di.xml: RemoteAddress trusts HTTP_X_FORWARDED_FOR');
        self::assertSame(['trusts_forwarded_ip'], $setting->flags);
        self::assertSame(AuthLevel::ANONYMOUS, $setting->auth);
        self::assertSame(['Flag_Bad' => ['trusts_forwarded_ip']], self::byModule(EntryPoint::CODE, 'Flag\Bad\Model\ClientIp::get()'));
        self::assertSame([], self::byModule(EntryPoint::CODE, 'Flag\Good\Model\ClientIp::get()'), 'A trusted proxy check clears it.');
    }

    /** From the held-out miss analysis: Loki AdminComponents allowed any action with no ACL resource set. */
    public function testPermissionCheckThatFailsOpen(): void
    {
        $helper = self::entry(EntryPoint::CODE, 'Flag\Bad\Model\Acl\ActionPermission::isAllowed()');
        self::assertSame(['acl_fail_open'], $helper->flags);
        self::assertSame(AuthLevel::ADMIN, $helper->auth);
        self::assertSame([], self::byModule(EntryPoint::CODE, 'Flag\Good\Model\Acl\ActionPermission::isAllowed()'), 'Returning false for an empty resource clears it.');
        self::assertSame([], self::byModule(EntryPoint::CODE, 'Flag\Good\Model\Acl\BlockFilter::visible()'), 'A callback that narrows a list after the request was checked is not the check (Loki Components 2.11.0).');
    }

    /** From the held-out miss analysis: Consent Mode, Google Tag Manager 2, NextGenImages, Loki Components. */
    public function testTemplateOutputToReview(): void
    {
        $bad = self::entry(EntryPoint::TEMPLATE, 'Flag_Bad::search.phtml');
        self::assertSame(['unescaped_output', 'form_key_in_page'], $bad->flags);
        self::assertSame(['6: $block->getSearchTerm()', '7: $data'], $bad->extra['unescaped']);
        self::assertSame([8], $bad->extra['form_key_lines']);
        self::assertSame([], self::byModule(EntryPoint::TEMPLATE, 'Flag_Good::search.phtml'), 'escapeJs(), JSON_HEX_TAG, a ternary of literals, a form field and x-magento-init clear it.');
        self::assertSame(['Flag_Bad' => ['unescaped_output']], self::byModule(EntryPoint::CODE, 'Flag\Bad\Model\PictureTag::attributes()'), 'DOM attribute values written back into HTML.');
        self::assertSame([], self::byModule(EntryPoint::CODE, 'Flag\Good\Model\PictureTag::attributes()'));

        $markdown = (new MapMarkdown())->render(self::$map ?? (new MapBuilder())->build(self::STORE));
        self::assertStringContainsString('<details><summary>To review: output that may not be escaped (XSS)</summary>', $markdown);
        self::assertStringContainsString('1 storefront template that prints the form key into a script: `Flag_Bad::search.phtml`', $markdown);
    }
}

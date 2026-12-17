<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use WHMCS\Module\Server\PanelAlpha\Models\Product;

/**
 * The plan's onboarding method (configoption6) and "ask for domain" (configoption7) decide whether the
 * order form shows the domain field.
 *
 * The panel saves config.onboarding.method as "simple" or "advanced" (older plans: "quick", "standard",
 * "super_quick"). Module versions up to 1.7.0 saved the translated label in configoption6 and the raw
 * plan value ("1") in configoption7, so those must keep working.
 */
class ProductOnboardingTest extends TestCase
{
    /**
     * @return array<string, array{string, string, int}>
     */
    public static function domainFieldCases(): array
    {
        return [
            'advanced always asks' => ['advanced', '', 1],
            'simple with ask for domain' => ['simple', 'on', 1],
            'simple without ask for domain' => ['simple', '', 0],
            'simple with the raw plan value' => ['simple', '1', 1],
            'old standard key' => ['standard', '', 1],
            'old super_quick key with ask for domain' => ['super_quick', 'on', 1],
            'old quick key without ask for domain' => ['quick', '', 0],
            'old Standard label' => ['Standard', '', 1],
            'old Quick label with ask for domain' => ['Quick', 'on', 1],
            'old Super Quick label without ask for domain' => ['Super Quick', '', 0],
            'old German Schnell label with ask for domain' => ['Schnell', 'on', 1],
            'unknown method' => ['something', 'on', 0],
            'empty method' => ['', 'on', 0],
        ];
    }

    /**
     * @dataProvider domainFieldCases
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testDomainFieldFollowsTheOnboardingMethod(string $method, string $askForDomain, int $expected): void
    {
        $product = $this->product('on', $method, $askForDomain);

        $product->setShowDomainOption();

        $this->assertSame($expected, $product->showdomainoptions);
        $this->assertSame(1, $product->saveCount);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testNoDomainFieldWithoutAutomaticInstall(): void
    {
        $product = $this->product('', 'advanced', 'on');

        $product->setShowDomainOption();

        $this->assertSame(0, $product->showdomainoptions);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function languages(): array
    {
        return ['english' => ['english'], 'german' => ['german']];
    }

    /**
     * @dataProvider languages
     */
    public function testEveryLanguageNamesTheNewMethods(string $language): void
    {
        $_LANG = [];
        include __DIR__ . '/../../modules/servers/panelalpha/lang/' . $language . '.php';

        foreach (['simple', 'advanced'] as $method) {
            $this->assertNotEmpty($_LANG['aa']['product']['onboarding']['name'][$method] ?? null, "name.$method");
            $this->assertNotEmpty($_LANG['aa']['product']['onboarding']['description'][$method] ?? null, "description.$method");
        }
    }

    private function product(string $automaticInstall, string $method, string $askForDomain): Product
    {
        // Other tests stub Product itself; this one runs in its own process with the real class.
        require_once dirname(__DIR__) . '/support/EloquentModelStub.php';

        $product = new Product();
        $product->configoption2 = $automaticInstall;
        $product->configoption6 = $method;
        $product->configoption7 = $askForDomain;
        $product->showdomainoptions = -1;

        return $product;
    }
}

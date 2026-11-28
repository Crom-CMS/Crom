<?php

declare(strict_types=1);
use Crom\Crom;

/**
 * Smoke verification of "Phase 3 is done when" items that are also covered in depth
 * by dedicated milestone suites. This file keeps the release gate readable.
 */
it('verifies phase 3 done-when suite coverage markers', function () {
    $root = dirname(__DIR__);
    $required = [
        'MultisiteTest.php' => '1. multi-site EN/FR',
        'RevisionsTest.php' => '2. revisions / scheduling',
        'SearchTest.php' => '3. search',
        'RestApiTest.php' => '4. REST API',
        'GraphQlTest.php' => '4. GraphQL API',
        'StaticCachingTest.php' => '5. static caching',
        'CustomResourcesTest.php' => '6. custom resources',
        'SeoHealthTest.php' => '7. SEO health / social images',
        'GitTest.php' => '8. Git integration',
        'AddonTest.php' => '9. add-ons / scaffolding',
        'Import/WordPressImportTest.php' => '9. WordPress import',
        'Import/ExportImportTest.php' => '9. backups restore',
        'Doctor/DoctorTest.php' => '9. crom:doctor',
        'InstallTest.php' => '10. install E2E both drivers',
        'Security/PermissionEnumerationTest.php' => 'M35 security enumeration',
        'Security/HardeningTest.php' => 'M35 XSS/CSRF/Livewire/rate limits',
        'Security/UploadHardeningTest.php' => 'M35 upload hardening',
        'Security/PathTraversalTest.php' => 'M35 path traversal',
        'Security/AccessibilitySmokeTest.php' => 'M35 CP a11y smoke',
        'BenchmarkTest.php' => 'M35 benchmarks',
    ];

    foreach ($required as $file => $label) {
        expect(is_file($root.'/Feature/'.$file))->toBeTrue($label.' missing: '.$file);
    }

    expect(Crom::VERSION)->toBe('1.0.1');
});

<?php

use PHPUnit\Framework\TestCase;

/**
 * The module is not affiliated with Common-Services any more, but the license (CC BY-SA 4.0) requires to keep the
 * attribution to the original author. Links must point to this repository, not to the original one.
 */
class AttributionTest extends TestCase
{
    const REPOSITORY_URL = 'https://github.com/JD-DA/lapostesuivi';

    /**
     * @return string[] module files shipped in the zip, relative to the module root
     */
    private static function moduleFiles()
    {
        $root = dirname(dirname(__DIR__));
        $files = array();
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            $path = substr($file->getPathname(), strlen($root) + 1);
            if (preg_match('#^(\.git|tests|vendor|\.github)(/|$)#', $path)) {
                continue;
            }
            if (preg_match('/\.(php|tpl|js|css|md|html|json|tex)$/', $path)) {
                $files[] = $path;
            }
        }

        sort($files);

        return $files;
    }

    private static function read($path)
    {
        return file_get_contents(dirname(dirname(__DIR__)).'/'.$path);
    }

    public function testRepositoryConstant()
    {
        $this->assertSame(self::REPOSITORY_URL, LaPosteSuiviConstantInterface::REPOSITORY_URL);
    }

    public function testNoLinkToTheOriginalRepositoryOrToCommonServices()
    {
        $forbidden = array(
            'github.com/Common-Services',
            'blog.common-services.com',
            'addons.prestashop.com/fr/58_common-services',
            'common-services-banner',
        );

        foreach (self::moduleFiles() as $path) {
            $content = self::read($path);
            foreach ($forbidden as $needle) {
                $this->assertStringNotContainsStringIgnoringCase($needle, $content, $path.' links to '.$needle);
            }
        }

        $this->assertFileDoesNotExist(dirname(dirname(__DIR__)).'/views/img/common-services-banner.png');
    }

    public function testBugReportsGoToThisRepository()
    {
        $this->assertStringContainsString('{$lps_repository_url', self::read('views/templates/admin/configure.tpl'));
        $this->assertStringContainsString(self::REPOSITORY_URL.'/issues', self::read('README.md'));
        $this->assertStringContainsString(self::REPOSITORY_URL, self::read('CONTRIBUTING.md'));
        $this->assertStringContainsString(self::REPOSITORY_URL, self::read('documentation/contributing.html'));
    }

    public function testAttributionToTheOriginalAuthorIsKept()
    {
        $this->assertStringContainsString('Common-Services', self::read('views/templates/admin/configure.tpl'));
        $this->assertStringContainsString('debuss-a', self::read('README.md'));

        // Header of every source file: author and copyright of the original module.
        foreach (self::moduleFiles() as $path) {
            if (!preg_match('/\.(php|tpl|js|css)$/', $path) || strpos($path, 'translations/') === 0) {
                continue;
            }
            $content = self::read($path);
            if (strpos($content, '@copyright 2007-2018 PrestaShop SA') !== false) {
                continue; // index.php file copied from PrestaShop
            }
            $this->assertStringContainsString('@copyright Copyright (c) 2018 Common-Services', $content, $path);
        }
    }
}

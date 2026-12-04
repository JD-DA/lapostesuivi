<?php

use PHPUnit\Framework\TestCase;

class DocumentationTest extends TestCase
{
    private $module_dir;

    protected function setUp(): void
    {
        $this->module_dir = sys_get_temp_dir().'/lps-doc-'.uniqid().'/';
        mkdir($this->module_dir.'documentation', 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->module_dir.'documentation/*') as $file) {
            unlink($file);
        }
        rmdir($this->module_dir.'documentation');
        rmdir($this->module_dir);
    }

    public function testEveryLanguageHasASource()
    {
        $root = dirname(dirname(__DIR__));
        foreach (LaPosteSuiviTools::$documentation_languages as $iso) {
            $this->assertFileExists($root.'/documentation/src/lapostesuivi-'.$iso.'.tex');
        }
        $this->assertSame(array('fr', 'en', 'es', 'de'), LaPosteSuiviTools::$documentation_languages);
    }

    public function testLanguageOfTheEmployeeFirst()
    {
        $links = LaPosteSuiviTools::getDocumentationLinks($this->module_dir, '/modules/lapostesuivi/', 'DE');
        $this->assertSame(array('de', 'fr', 'en', 'es'), array_keys($links));

        $links = LaPosteSuiviTools::getDocumentationLinks($this->module_dir, '/modules/lapostesuivi/', 'it');
        $this->assertSame(array('en', 'fr', 'es', 'de'), array_keys($links), 'English when there is no documentation in this language');
    }

    public function testLinksToTheShippedFiles()
    {
        foreach (array('fr', 'en') as $iso) {
            touch($this->module_dir.'documentation/lapostesuivi-'.$iso.'.pdf');
        }

        $links = LaPosteSuiviTools::getDocumentationLinks($this->module_dir, '/modules/lapostesuivi/', 'fr');

        $this->assertSame('/modules/lapostesuivi/documentation/lapostesuivi-fr.pdf', $links['fr']);
        $this->assertSame('/modules/lapostesuivi/documentation/lapostesuivi-en.pdf', $links['en']);
        // Not shipped: the file attached to the latest GitHub release.
        $this->assertSame(
            'https://github.com/JD-DA/lapostesuivi/releases/latest/download/lapostesuivi-es.pdf',
            $links['es']
        );
    }

    public function testImagesOfTheReadmeAndOfTheDocumentationExist()
    {
        $root = dirname(dirname(__DIR__));
        preg_match_all('/\]\(((?!https?:)[^)]+\.png)\)/', file_get_contents($root.'/README.md'), $matches);
        $this->assertNotEmpty($matches[1], 'The README shows screenshots');
        foreach ($matches[1] as $image) {
            $this->assertFileExists($root.'/'.$image);
        }

        foreach (LaPosteSuiviTools::$documentation_languages as $iso) {
            $source = file_get_contents($root.'/documentation/src/lapostesuivi-'.$iso.'.tex');
            preg_match('/\\\\newcommand\{\\\\img\}\[1\]\{(\w+)\//', $source, $folder);
            preg_match_all('/\\\\screenshot\{\\\\img\{([^}]+)\}\}/', $source, $images);
            $this->assertNotEmpty($images[1], $iso);
            foreach ($images[1] as $image) {
                $this->assertFileExists($root.'/documentation/src/images/'.$folder[1].'/'.$image, $iso);
            }
        }
    }
}

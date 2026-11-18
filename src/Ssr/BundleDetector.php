<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Ssr;

use Cake\Core\Configure;

/**
 * SSR bundle detector.
 */
class BundleDetector
{
    /**
     * Detect and return the path to the SSR bundle file.
     *
     * @return string|null
     */
    public function detect(): ?string
    {
        $candidates = [
            Configure::read('InertiaCakephp.ssr.bundle'),
            ROOT . DS . 'bootstrap' . DS . 'ssr' . DS . 'ssr.js',
            ROOT . DS . 'bootstrap' . DS . 'ssr' . DS . 'app.js',
            ROOT . DS . 'bootstrap' . DS . 'ssr' . DS . 'ssr.mjs',
            ROOT . DS . 'bootstrap' . DS . 'ssr' . DS . 'app.mjs',
            WWW_ROOT . 'js' . DS . 'ssr.js',
            WWW_ROOT . 'js' . DS . 'app.js',
        ];

        foreach ($candidates as $path) {
            if (is_string($path) && $path !== '' && file_exists($path)) {
                return $path;
            }
        }

        return null;
    }
}

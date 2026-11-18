<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Manifest;

use Crustum\InertiaCakephp\InertiaCakephpPlugin;
use Crustum\PluginManifest\Manifest\ManifestOps;

/**
 * Standalone manifest provider for Crustum/InertiaCakephp.
 *
 * Plain class without interface or trait dependencies, so the plugin loads
 * and runs without `crustum/plugin-manifest` installed. Discovered by the
 * installer through the provider convention when the plugin class itself
 * provides no manifest. All package references stay inside method bodies,
 * which only execute when the installer (and therefore the package) exists.
 */
final class InertiaCakephpManifest
{
    /**
     * Plugin install assets via crustum/plugin-manifest.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function manifest(): array
    {
        $pluginPath = dirname(__DIR__, 2);
        $plugin = ManifestOps::pluginName(InertiaCakephpPlugin::class);

        return array_merge(
            ManifestOps::manifestConfig(
                $plugin,
                $pluginPath . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'inertia_cakephp.php',
                CONFIG . 'inertia_cakephp.php',
                false,
            ),
            ManifestOps::manifestBootstrapAppend(
                $plugin,
                "if (file_exists(CONFIG . 'inertia_cakephp.php')) {\n    Configure::load('inertia_cakephp', 'default');\n}",
                '// InertiaCakephp Plugin Configuration',
            ),
            ManifestOps::manifestStarRepo($plugin, 'Crustum/InertiaCakephp'),
        );
    }
}

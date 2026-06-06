<?php
namespace Config;

class Autoload {
    public static function register() {
        // Autoload para App
        spl_autoload_register(function ($class) {
            $prefix = 'App\\';
            $base_dir = __DIR__ . '/../scr/';

            $len = strlen($prefix);
            if (strncmp($prefix, $class, $len) !== 0) {
                return;
            }

            $relative_class = substr($class, $len);
            $file = $base_dir . str_replace('\\', '/', $relative_class) . '.php';

            if (file_exists($file)) {
                require $file;
            }
        });

        // Autoload para Config
        spl_autoload_register(function ($class) {
            if (strpos($class, 'Config\\') === 0) {
                $relative_class = substr($class, 7);
                $file = __DIR__ . '/' . $relative_class . '.php';

                if (file_exists($file)) {
                    require $file;
                }
            }
        });
    }
}

Autoload::register();

// Carregar autoloader do Composer (PHPMailer)
if (file_exists(__DIR__ . '/../vendor/autoload.php')) {
    require_once __DIR__ . '/../vendor/autoload.php';
}
?>
<?php

declare(strict_types=1);

namespace YoolabPopups;

use YOOtheme\Translator;

/**
 * Adds this plugin's translations to YOOtheme's Translator on `customizer.init`, before YOOtheme
 * sends its locales to the customizer (LoadConfigData, priority -20), so the builder shows the
 * Popup element's labels in the admin's language.
 */
final class CustomizerTranslations
{
    public function __construct(private readonly Translator $translator) {}

    public function handle(): void
    {
        Guard::run('customizer', function (): void {
            // Bundled file first, then the site's overrides: later files win (Translator::addResource merges).
            foreach (I18n::files($this->translator->getLocale()) as $file) {
                // YOOtheme reads the file again and would take the whole customizer down with a damaged one.
                if (I18n::read($file) !== []) {
                    $this->translator->addResource($file);
                }
            }
        });
    }
}

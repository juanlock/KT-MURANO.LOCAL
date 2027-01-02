<?php

use App\Support\BusinessTypes;
use App\Support\TranslationKeys;
use Illuminate\Database\Migrations\Migration;

/**
 * Political organization business type (2027-01-01): Spanish names of its expense
 * categories. By key, only empty cells are filled: safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (BusinessTypes::categoryTranslations() as $name => $es) {
            TranslationKeys::ensure($name, ['es' => $es]);
        }
    }

    public function down(): void
    {
        // Translations are kept (other rows may use the same keys).
    }
};

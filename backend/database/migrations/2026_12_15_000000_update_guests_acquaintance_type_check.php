<?php

use App\Enums\AcquaintanceTypesEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! $this->usingPostgres()) {
            return;
        }

        $allowedValues = array_map(
            fn (AcquaintanceTypesEnum $type) => $type->value,
            AcquaintanceTypesEnum::cases(),
        );

        $this->replaceAcquaintanceTypeCheckConstraint($allowedValues);
    }

    private function usingPostgres(): bool
    {
        return DB::connection()->getDriverName() === 'pgsql';
    }

    /**
     * @param  array<int, string>  $allowedValues
     */
    private function replaceAcquaintanceTypeCheckConstraint(array $allowedValues): void
    {
        $quotedValues = implode(', ', array_map(
            fn (string $value) => DB::connection()->getQueryGrammar()->quoteString($value),
            $allowedValues,
        ));

        DB::statement('ALTER TABLE guests DROP CONSTRAINT IF EXISTS guests_acquaintance_type_check');
        DB::statement("ALTER TABLE guests ADD CONSTRAINT guests_acquaintance_type_check CHECK (acquaintance_type IN ({$quotedValues}))");
    }
};

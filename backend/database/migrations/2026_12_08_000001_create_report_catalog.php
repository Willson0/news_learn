<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('instruments', function (Blueprint $table) {
            $table->string('icon_path')->nullable();
        });
        $instruments = [
            ['key' => 'gold', 'label' => 'Золото', 'category' => 'metal'],
            ['key' => 'silver', 'label' => 'Серебро', 'category' => 'metal'],
            ['key' => 'platinum', 'label' => 'Платина', 'category' => 'metal'],
            ['key' => 'wti', 'label' => 'Нефть WTI', 'category' => 'oil'],
            ['key' => 'brent', 'label' => 'Нефть Brent', 'category' => 'oil'],
            ['key' => 'usd', 'label' => 'USD', 'category' => 'currency'],
            ['key' => 'eur', 'label' => 'EUR', 'category' => 'currency'],
            ['key' => 'eurusd', 'label' => 'EUR/USD', 'category' => 'currency'],
            ['key' => 'gas', 'label' => 'Натуральный газ', 'category' => 'gas'],
            ['key' => 'btc', 'label' => 'Биткоин', 'category' => 'crypto'],
            ['key' => 'helium', 'label' => 'Гелий', 'category' => 'gas'],
        ];
        $icons = ['gold' => 'gold', 'silver' => 'silver', 'platinum' => 'plat', 'wti' => 'oil', 'brent' => 'oil', 'usd' => 'usd', 'eur' => 'eur', 'eurusd' => 'eur', 'gas' => 'gas', 'btc' => 'btc', 'helium' => 'gas'];
        foreach ($instruments as $index => $item) {
            DB::table('instruments')->insertOrIgnore($item + ['position' => $index]);
            DB::table('instruments')->where('key', $item['key'])->update(['icon_path' => 'material-icons/'.$icons[$item['key']].'.png']);
        }
        Schema::create('report_statuses', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->string('label');
            $table->unsignedInteger('position');
            $table->boolean('visible');
            $table->boolean('notify');
        });
        $labels = ['draft' => 'Черновик', 'hot' => 'С пылу с жару', 'actual' => 'Актуальное', 'inactual' => 'Не актуально', 'archive' => 'Архивное'];
        foreach (DB::table('reports')->distinct()->pluck('status') as $key) {
            $labels[$key] ??= $key;
        }
        foreach (array_keys($labels) as $position => $key) {
            DB::table('report_statuses')->insert([
                'key' => $key, 'label' => $labels[$key], 'position' => $position,
                'visible' => $key !== 'draft', 'notify' => $key !== 'draft',
            ]);
        }
        Schema::table('reports', function (Blueprint $table) {
            $table->foreign('status')->references('key')->on('report_statuses')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('reports', fn (Blueprint $table) => $table->dropForeign(['status']));
        Schema::dropIfExists('report_statuses');
        Schema::table('instruments', fn (Blueprint $table) => $table->dropColumn('icon_path'));
    }
};

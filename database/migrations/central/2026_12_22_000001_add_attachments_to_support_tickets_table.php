<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::connection('mysql')->hasColumn('support_tickets', 'attachments')) {
            Schema::connection('mysql')->table('support_tickets', function (Blueprint $table) {
                $table->json('attachments')->nullable()->after('description');
            });
        }
    }

    public function down(): void
    {
        if (Schema::connection('mysql')->hasColumn('support_tickets', 'attachments')) {
            Schema::connection('mysql')->table('support_tickets', function (Blueprint $table) {
                $table->dropColumn('attachments');
            });
        }
    }
};

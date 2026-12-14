<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // У старых клиентов автор сообщения мог ещё не иметь отметки прочтения.
        DB::table('chat_reads')->insertOrIgnoreUsing(['chat_id', 'user_id'],
            DB::table('messages')->join('chats', 'chats.id', '=', 'messages.chat_id')
                ->where('chats.section', 'reports')->whereNotNull('messages.user_id')
                ->select('messages.chat_id', 'messages.user_id')->distinct()
        );
    }

    public function down(): void
    {
        // Записи прочтения продолжают использоваться предыдущими версиями.
    }
};

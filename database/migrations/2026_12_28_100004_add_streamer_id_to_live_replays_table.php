<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 运行迁移：为 live_replays 增加 streamer_id 外键关联
     */
    public function up(): void
    {
        Schema::table('live_replays', function (Blueprint $table) {
            $table->foreignId('streamer_id')
                ->nullable()
                ->after('slug')
                ->constrained('streamers')
                ->nullOnDelete()
                ->comment('关联主播表 ID');

            $table->index(['streamer_id', 'deleted_at'], 'idx_live_replays_streamer_id_deleted');
        });
    }

    /**
     * 回滚迁移
     */
    public function down(): void
    {
        Schema::table('live_replays', function (Blueprint $table) {
            $table->dropIndex('idx_live_replays_streamer_id_deleted');
            $table->dropConstrainedForeignId('streamer_id');
        });
    }
};

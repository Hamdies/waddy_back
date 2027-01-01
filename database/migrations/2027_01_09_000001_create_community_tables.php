<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Maadi Community: what Waddy asks, announces and invites to. One post can be an
 * announcement or an event, and any post can ask something: a choice, a rating or ideas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('community_posts', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20); // announcement, event, poll
            $table->boolean('is_on')->default(true);
            $table->boolean('pinned')->default(false);
            $table->unsignedBigInteger('zone_id')->nullable(); // null: every area whose community is on
            $table->string('title_en', 191)->nullable();
            $table->string('title_ar', 191)->nullable();
            $table->text('text_en')->nullable();
            $table->text('text_ar')->nullable();
            $table->string('image')->nullable();
            $table->dateTime('show_from');
            $table->dateTime('show_until'); // after it the post is in the past ones

            // An event
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->string('venue_en', 191)->nullable();
            $table->string('venue_ar', 191)->nullable();
            $table->string('address', 500)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();

            // A question
            $table->string('ask', 20)->default('none'); // none, choice, rating, ideas
            $table->string('question_en', 191)->nullable();
            $table->string('question_ar', 191)->nullable();
            $table->dateTime('closes_at')->nullable();
            $table->string('results', 20)->default('after_close'); // after_close, after_vote, only_us (never sent to customers)

            // What came of it
            $table->string('outcome', 20)->default('none'); // none, planned, done, not_now
            $table->string('outcome_en', 500)->nullable();
            $table->string('outcome_ar', 500)->nullable();
            $table->dateTime('outcome_at')->nullable();

            $table->string('button', 20)->default('none'); // none, store, link
            $table->string('button_value')->nullable();
            $table->string('button_en', 60)->nullable();
            $table->string('button_ar', 60)->nullable();
            $table->unsignedBigInteger('admin_id')->nullable();

            // Notifications: wanted or not, and when each one went out. Each goes out once.
            $table->boolean('notify')->default(true);
            $table->dateTime('told_new_at')->nullable();
            $table->dateTime('told_result_at')->nullable();
            $table->dateTime('told_start_at')->nullable();
            $table->timestamps();

            $table->index(['is_on', 'show_until', 'show_from']);
        });

        Schema::create('community_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_post_id')->constrained('community_posts')->cascadeOnDelete();
            $table->string('name_en', 100)->nullable();
            $table->string('name_ar', 100)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        // A choice or a rating. Who deletes their account leaves the vote behind without a
        // name, so a result never changes afterwards.
        Schema::create('community_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_post_id')->constrained('community_posts')->cascadeOnDelete();
            $table->foreignId('community_option_id')->nullable()->constrained('community_options')->restrictOnDelete();
            $table->unsignedTinyInteger('score')->nullable();
            $table->string('comment', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('zone_id')->nullable();
            $table->timestamps();

            $table->unique(['community_post_id', 'user_id']); // one per account, kept by the database
            $table->index(['community_post_id', 'community_option_id'], 'community_votes_count_idx');
        });

        Schema::create('community_ideas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_post_id')->constrained('community_posts')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('text', 120);   // as written
            $table->string('words', 120);  // the same without what does not matter, to count it
            $table->string('group_name', 120)->nullable(); // what the admin put it under
            $table->unsignedBigInteger('zone_id')->nullable();
            $table->timestamps();

            $table->unique(['community_post_id', 'user_id', 'words'], 'community_ideas_once');
        });

        Schema::create('community_interests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_post_id')->constrained('community_posts')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['community_post_id', 'user_id']);
        });
    }

    public function down(): void
    {
        foreach (['interests', 'ideas', 'votes', 'options', 'posts'] as $table) {
            Schema::dropIfExists("community_$table");
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Recipe management: recipe cards (dish or prep), versioned, with ingredient lines and sub-recipe links.
 * A recipe "family" is identified by recipe_key. Each version is a row; published rows are immutable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ingredients', function (Blueprint $table) {
            if (! Schema::hasColumn('ingredients', 'dietary_class')) {
                // veg, non_veg, egg, vegan
                $table->string('dietary_class', 20)->nullable()->after('is_returnable');
            }
            if (! Schema::hasColumn('ingredients', 'contains_onion_garlic')) {
                $table->boolean('contains_onion_garlic')->default(false)->after('dietary_class');
            }
            if (! Schema::hasColumn('ingredients', 'allergens')) {
                $table->json('allergens')->nullable()->after('contains_onion_garlic');
            }
        });

        if (! Schema::hasTable('recipes')) {
            Schema::create('recipes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id')->default(1);
                $table->uuid('recipe_key');
                $table->unsignedInteger('version')->default(1);
                $table->string('kind', 10); // dish | prep
                $table->string('status', 12)->default('draft'); // draft | published | retired
                $table->json('name');
                $table->unsignedBigInteger('product_id')->nullable(); // dish family links to a menu product
                $table->string('cuisine', 60)->nullable();
                $table->string('spice_level', 20)->nullable();
                $table->text('method')->nullable(); // numbered steps, one per line
                $table->string('serving_tool', 80)->nullable();
                $table->decimal('portion_qty', 12, 4)->default(1);
                $table->string('portion_unit', 20)->nullable();
                $table->decimal('batch_yield_qty', 12, 4)->nullable(); // measured batch output in portion_unit
                $table->boolean('yield_measured')->default(false);
                $table->string('dietary_class', 20)->nullable(); // derived
                $table->boolean('jain_safe')->default(true); // derived
                $table->json('allergens')->nullable(); // derived
                $table->decimal('cost_per_portion', 14, 4)->nullable(); // last calculated
                $table->timestamp('cost_calculated_at')->nullable();
                $table->timestamp('published_at')->nullable();
                $table->unsignedBigInteger('published_by')->nullable();
                $table->timestamps();

                $table->unique(['recipe_key', 'version']);
                $table->index(['kind', 'status']);
                $table->index('product_id');
            });
        }

        if (! Schema::hasTable('recipe_lines')) {
            Schema::create('recipe_lines', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('recipe_id');
                $table->string('line_type', 10); // ingredient | prep
                $table->unsignedBigInteger('ingredient_id')->nullable();
                $table->uuid('sub_recipe_key')->nullable(); // prep family, resolved to its published version
                $table->decimal('quantity', 14, 4);
                $table->string('unit', 20)->nullable();
                $table->decimal('loss_pct', 6, 2)->default(0); // trimming, cooking or soaking loss
                $table->unsignedInteger('sort')->default(0);
                $table->timestamps();

                $table->index('recipe_id');
                $table->foreign('recipe_id')->references('id')->on('recipes')->cascadeOnDelete();
            });
        }

        if (! Schema::hasColumn('products', 'recipe_key')) {
            Schema::table('products', function (Blueprint $table) {
                $table->uuid('recipe_key')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (Schema::hasColumn('products', 'recipe_key')) {
                $table->dropColumn('recipe_key');
            }
        });
        Schema::dropIfExists('recipe_lines');
        Schema::dropIfExists('recipes');
        Schema::table('ingredients', function (Blueprint $table) {
            foreach (['allergens', 'contains_onion_garlic', 'dietary_class'] as $c) {
                if (Schema::hasColumn('ingredients', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};

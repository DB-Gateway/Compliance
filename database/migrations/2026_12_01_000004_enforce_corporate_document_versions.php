<?php

use App\Models\Company;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('corporate_documents', function (Blueprint $table) {
            $table->string('current_key', 80)->nullable();
        });

        $groups = DB::table('corporate_documents')
            ->select('company_id', 'document_type')
            ->distinct()
            ->get();

        foreach ($groups as $group) {
            $currentIds = DB::table('corporate_documents')
                ->where('company_id', $group->company_id)
                ->where('document_type', $group->document_type)
                ->where('is_current', true)
                ->orderByDesc('id')
                ->pluck('id');

            if ($currentIds->count() > 1) {
                DB::table('corporate_documents')
                    ->whereIn('id', $currentIds->slice(1)->all())
                    ->update(['is_current' => false]);
            }

            $usedVersions = [];
            $versions = DB::table('corporate_documents')
                ->where('company_id', $group->company_id)
                ->where('document_type', $group->document_type)
                ->orderBy('id')
                ->get();

            foreach ($versions as $row) {
                $version = (int) $row->version_number;
                if (isset($usedVersions[$version])) {
                    $version = max(array_keys($usedVersions)) + 1;
                    DB::table('corporate_documents')->where('id', $row->id)->update(['version_number' => $version]);
                }
                $usedVersions[$version] = true;
            }

            $keeperId = DB::table('corporate_documents')
                ->where('company_id', $group->company_id)
                ->where('document_type', $group->document_type)
                ->where('is_current', true)
                ->value('id');

            if ($keeperId) {
                DB::table('corporate_documents')->where('id', $keeperId)->update([
                    'current_key' => $group->company_id.':'.$group->document_type,
                ]);
            }
        }

        Schema::table('corporate_documents', function (Blueprint $table) {
            $table->unique(['company_id', 'document_type', 'version_number'], 'corp_docs_company_type_version_unique');
            $table->unique('current_key', 'corp_docs_current_key_unique');
        });

        foreach (Company::query()->whereNull('document_acronym')->orderBy('id')->get() as $company) {
            $company->document_acronym = Company::uniqueDocumentAcronym($company->legal_name, $company->id);
            $company->saveQuietly();
        }
    }

    public function down(): void
    {
        Schema::table('corporate_documents', function (Blueprint $table) {
            $table->dropUnique('corp_docs_current_key_unique');
            $table->dropUnique('corp_docs_company_type_version_unique');
            $table->dropColumn('current_key');
        });
    }
};

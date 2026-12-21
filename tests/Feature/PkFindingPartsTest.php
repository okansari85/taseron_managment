<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SuperAdminExpertOnboardingService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * 3B ekipman görünümü: bulgu parçaları (pk_findings.parts), ekipman detayında açık bulgular + tür slug'ı ve bir seferlik
 * pk:finding-parts aktarımı. Bellekteki sqlite; ekipman tarafı tablolar yalnız ekipman detayının okuduğu kolonlarla kurulur.
 */
class PkFindingPartsTest extends TestCase
{
    private const MIGRATIONS = [
        '0001_01_01_000000_create_users_table.php',
        '2026_08_17_143227_create_tenants_table.php',
        '2026_08_17_212633_create_permission_tables.php',
        '2026_08_21_000000_add_logo_path_to_tenants_table.php',
        '2026_09_03_000001_create_user_scopes_table.php',
        '2026_09_04_000002_add_contractor_id_to_users_table.php',
        '2026_09_04_000003_add_is_expert_to_users_table.php',
        '2026_09_05_000002_add_featured_brand_id_to_tenants_table.php',
        '2026_09_07_000005_add_operational_area_enabled_to_tenants_table.php',
        '2026_09_07_000008_add_location_view_mode_to_tenants_table.php',
        '2026_09_22_000001_add_tenant_type_to_tenants_table.php',
        '2026_09_22_140000_create_expert_invitations_table.php',
        '2026_09_29_100000_create_pk_account_users_table.php',
        '2026_10_03_130000_create_pk_billing_tables.php',
        '2026_10_10_090000_add_workplace_limit_to_pk_billing.php',
        '2026_11_07_100000_create_pk_payment_orders_table.php',
        '2026_11_07_110000_add_paid_until_and_agreements_version.php',
        '2026_11_12_120000_create_pk_findings_tables.php',
        '2026_12_22_100000_add_parts_to_pk_findings_table.php',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.sqlite.foreign_key_constraints' => false]);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--path' => array_map(fn ($f) => 'database/migrations/' . $f, self::MIGRATIONS)]);
        Role::findOrCreate('tenant', 'web');
        Role::findOrCreate('isg', 'web');

        $table = fn (string $name, array $columns) => Schema::create($name, function (Blueprint $t) use ($columns) {
            $t->id();
            foreach ($columns as $column) {
                $t->string($column)->nullable();
            }
            $t->timestamps();
        });
        $table('locations', ['tenant_id', 'name', 'is_active']);
        $table('location_business_entities', ['location_id', 'is_active']);
        $table('periodic_equipment_categories', ['slug', 'name']);
        $table('periodic_equipment_types', ['category_id', 'slug', 'name', 'default_period_months', 'variants', 'variant_label']);
        $table('periodic_equipment_specs', ['equipment_type_id', 'key', 'name', 'unit', 'is_active', 'sort_order']);
        $table('periodic_equipment_spec_requests', ['tenant_id', 'pk_equipment_id', 'pk_inspection_id', 'status']);
        $table('pk_equipment', ['tenant_id', 'location_id', 'location_business_entity_id', 'equipment_type_id', 'name', 'code', 'last_status', 'is_active']);
        $table('pk_equipment_property_values', ['tenant_id', 'pk_equipment_id', 'field_key', 'created_by']);
        $table('pk_inspections', ['tenant_id', 'pk_equipment_id', 'control_date', 'created_by']);
        $table('pk_installations', ['tenant_id', 'location_id', 'location_business_entity_id', 'installation_type_id', 'name']);
        $table('pk_installation_reports', ['tenant_id']);
        $table('pk_installation_report_inspections', ['pk_installation_report_id', 'pk_inspection_id']);
        $table('pk_bulk_reports', ['tenant_id']);
        $table('pk_bulk_report_inspections', ['pk_bulk_report_id', 'pk_inspection_id']);
    }

    public function test_esleme_once_denenir_sonra_yazilir_ekipman_detayi_acik_bulgulari_parcalariyla_doner(): void
    {
        $result = app(SuperAdminExpertOnboardingService::class)->create('Uzman', 'Uzman Kişi', 'uzman@example.test');
        $tenantId = (int) $result['tenant']->id;
        $locationId = DB::table('locations')->insertGetId(['tenant_id' => $tenantId, 'name' => 'Merkez', 'is_active' => true]);
        $typeId = DB::table('periodic_equipment_types')->insertGetId(['slug' => 'forklift', 'name' => 'Forklift']);
        $equipmentId = DB::table('pk_equipment')->insertGetId(['tenant_id' => $tenantId, 'location_id' => $locationId, 'equipment_type_id' => $typeId, 'code' => 'FL-01', 'is_active' => true]);
        $finding = fn (string $text, string $status, ?int $tenant = null) => DB::table('pk_findings')->insertGetId([
            'tenant_id' => $tenant ?? $tenantId, 'pk_equipment_id' => $equipmentId, 'location_id' => $locationId,
            'text' => $text, 'text_key' => sha1($text), 'status' => $status,
        ]);
        $chain = $finding('Kaldırma zinciri gevşek', 'acik');
        $lights = $finding('Sol arka sinyal ve sağ ön far çalışmıyor', 'devam');
        $seat = $finding('Koltuk sensörü çalışmıyor', 'tekrar_kontrol');
        $closed = $finding('Dikiz aynası kırık', 'kapandi');
        $finding('Başka hesabın bulgusu', 'acik', $tenantId + 1);

        $file = tempnam(sys_get_temp_dir(), 'parca');
        file_put_contents($file, json_encode([
            'parcalar' => ['zincir' => 'Kaldırma zinciri', 'arka_sinyal_sol' => 'Sol arka sinyal', 'on_far_sag' => 'Sağ ön far', 'ayna' => 'Dikiz aynası'],
            'esleme' => [$chain => ['zincir'], $lights => ['arka_sinyal_sol', 'on_far_sag'], $closed => ['ayna'], 999999 => ['zincir']],
        ]));
        $bad = tempnam(sys_get_temp_dir(), 'parca');
        file_put_contents($bad, json_encode(['parcalar' => ['zincir' => 'Kaldırma zinciri'], 'esleme' => [$chain => ['zincir'], $lights => ['sinyal']]]));

        // Deneme: sayılar ve bulunamayan id yazılır, veritabanına dokunulmaz.
        $this->artisan('pk:finding-parts', ['file' => $file, '--dry' => true])
            ->expectsOutputToContain('3 bulgu güncellenecek')->expectsOutputToContain('Bulunamayan id: 999999')->assertSuccessful();
        // Dosyada bilinmeyen parça: hiçbir şey yazılmaz.
        $this->artisan('pk:finding-parts', ['file' => $bad])->assertFailed();
        $this->assertSame(0, DB::table('pk_findings')->whereNotNull('parts')->count());

        $this->artisan('pk:finding-parts', ['file' => $file])
            ->expectsOutputToContain('3 bulgu güncellendi')->expectsOutputToContain('Bulunamayan id: 999999')->assertSuccessful();
        unlink($file);
        unlink($bad);

        // Kapanmış ve başka hesabın bulgusu gelmez; parçası tanımlanmamış bulgu boş diziyle gelir.
        $this->actingAs(User::query()->findOrFail($result['user']['id']), 'sanctum')->withHeader('X-Tenant-ID', (string) $tenantId)
            ->getJson("/api/pk-equipment/{$equipmentId}")->assertOk()
            ->assertJsonPath('type.slug', 'forklift')
            ->assertJsonPath('open_findings', [
                ['id' => $chain, 'text' => 'Kaldırma zinciri gevşek', 'parts' => ['zincir'], 'status' => 'acik'],
                ['id' => $lights, 'text' => 'Sol arka sinyal ve sağ ön far çalışmıyor', 'parts' => ['arka_sinyal_sol', 'on_far_sag'], 'status' => 'devam'],
                ['id' => $seat, 'text' => 'Koltuk sensörü çalışmıyor', 'parts' => [], 'status' => 'tekrar_kontrol'],
            ]);
    }
}

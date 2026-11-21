<?php

use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerLocationCompanyController;
use App\Http\Controllers\CustomerLocationController;
use App\Http\Controllers\CustomerOrganizationController;
use App\Http\Controllers\CustomerOrganizationRenameController;
use App\Http\Controllers\CustomerPurgeController;
use App\Http\Controllers\ExpertCompanyController;
use App\Http\Controllers\PeriodicEquipmentCatalogController;
use App\Http\Controllers\PkAreaController;
use App\Http\Controllers\PkFineController;
use App\Http\Controllers\PkWorkplaceNameController;
use App\Http\Controllers\PkCustomerTypeController;
use App\Http\Controllers\PkOperationalUnitController;
use App\Http\Controllers\PkOrganizationNodeController;
use App\Http\Controllers\PkExpertOrganizationController;
use App\Http\Controllers\PkUserProfileController;
use App\Http\Controllers\PkBillingProfileController;
use App\Http\Controllers\PkOrganizationLabelController;
use App\Http\Controllers\PkBulkAnalysisController;
use App\Http\Controllers\PkBulkReportController;
use App\Http\Controllers\PkCompanyDeletionController;
use App\Http\Controllers\PkBulkReportMatchController;
use App\Http\Controllers\PkDashboardController;
use App\Http\Controllers\PkElectricalReportController;
use App\Http\Controllers\PkEquipmentController;
use App\Http\Controllers\PkInstallationController;
use App\Http\Controllers\PkInstallationReportAnalysisController;
use App\Http\Controllers\PkInstallationSystemRequestController;
use App\Http\Controllers\PkReportAnalysisHistoryController;
use App\Http\Controllers\PkReportAnalysisTestController;
use App\Http\Controllers\PkShortPromptTestController;
use App\Http\Controllers\PeriodicEquipmentSpecRequestController;
use App\Http\Controllers\PkAiSettingsController;
use App\Http\Controllers\PkBillingController;
use App\Http\Middleware\EnsurePkWorkplaceLimit;
use App\Http\Middleware\EnsurePkReadCredits;
use Illuminate\Support\Facades\Route;

Route::prefix('api')
    ->middleware(['auth:sanctum', 'tenant', 'workspace-context', 'web-role:super-admin,tenant,isg', \Illuminate\Routing\Middleware\SubstituteBindings::class])
    ->group(function () {
        Route::apiResource('customers', CustomerController::class)
            ->only(['index', 'store', 'update', 'destroy']);
        // pktakip: müşteriyi altındaki her şeyle (organizasyon, lokasyon, işyeri, ekipman, kontrol kaydı) birlikte silme.
        Route::get('customers/{customer}/purge-summary', [CustomerPurgeController::class, 'summary']);
        Route::delete('customers/{customer}/purge', [CustomerPurgeController::class, 'destroy']);

        Route::get('customers/{customer}/organizations', [CustomerOrganizationController::class, 'tree']);
        Route::post('customers/{customer}/organizations', [CustomerOrganizationController::class, 'store']);
        Route::post('customers/{customer}/organizations/{organization}', [CustomerOrganizationController::class, 'attach']);
        Route::delete('customers/{customer}/organizations/{organization}', [CustomerOrganizationController::class, 'detach']);

        Route::patch('customers/{customer}/organizations/{organization}', CustomerOrganizationRenameController::class);
        // pktakip: firma sayfasından tek organizasyon düğümünü silme (türden bağımsız; engelleri 422 ile bildirir).
        Route::delete('customers/{customer}/pk-organizations/{organization}', [PkOrganizationNodeController::class, 'destroy']);
        // pktakip: organizasyon düğümünün isteğe bağlı etiketi (Holding, Marka...), bireysel uzman.
        Route::get('customers/{customer}/pk-organization-labels', [PkOrganizationLabelController::class, 'index']);
        Route::patch('customers/{customer}/pk-organizations/{organization}/label', [PkOrganizationLabelController::class, 'update'])->whereNumber('organization');

        Route::get('customers/{customer}/locations',[CustomerLocationController::class, 'index']);
        Route::post('customers/{customer}/organizations/{organization}/locations', [CustomerLocationController::class, 'store']);
        // pktakip: lokasyon hesabın kaydı; ana firmaya bağı isteğe bağlı (kayıtlı lokasyonu ara / bağla / yalnız bu ana firmadan ayır).
        Route::get('customers/{customer}/pk-location-candidates', [\App\Http\Controllers\PkLocationLinkController::class, 'candidates']);
        Route::post('customers/{customer}/organizations/{organization}/pk-location-links', [\App\Http\Controllers\PkLocationLinkController::class, 'store']);
        Route::delete('customers/{customer}/pk-location-links/{location}', [\App\Http\Controllers\PkLocationLinkController::class, 'destroy']);
        // pktakip: yeni şemada sürükle-bırak (lokasyonu başka düğüme taşı, düğümün üstünü değiştir).
        Route::patch('customers/{customer}/pk-location-links/{location}', [\App\Http\Controllers\PkLocationLinkController::class, 'move']);
        Route::patch('customers/{customer}/pk-organizations/{organization}/parent', [\App\Http\Controllers\PkLocationLinkController::class, 'reparent'])->whereNumber('organization');
        // KSY-SIS yapısı: ana firmanın firmaları ve lokasyonun alt tesisleri.
        Route::get('customers/{customer}/firms', [\App\Http\Controllers\CustomerCompanyController::class, 'index']);
        Route::post('customers/{customer}/firms', [\App\Http\Controllers\CustomerCompanyController::class, 'store']);
        Route::delete('customers/{customer}/firms/{businessEntity}', [\App\Http\Controllers\CustomerCompanyController::class, 'destroy']);
        Route::get('locations/{location}/sub-facilities', [\App\Http\Controllers\SubFacilityController::class, 'index']);
        Route::post('locations/{location}/sub-facilities', [\App\Http\Controllers\SubFacilityController::class, 'store']);
        Route::patch('locations/{location}/sub-facilities/{subFacility}', [\App\Http\Controllers\SubFacilityController::class, 'update'])->whereNumber('subFacility');
        Route::delete('locations/{location}/sub-facilities/{subFacility}', [\App\Http\Controllers\SubFacilityController::class, 'destroy'])->whereNumber('subFacility');

        Route::get('customers/{customer}/locations/{location}/companies', [CustomerLocationCompanyController::class, 'index']);
        // pktakip: paketin işyeri limiti (Taşeron hesaplarında etkisiz).
        Route::post('customers/{customer}/locations/{location}/companies', [CustomerLocationCompanyController::class, 'store'])->middleware(EnsurePkWorkplaceLimit::class);
        Route::delete('customers/{customer}/locations/{location}/companies/{locationBusinessEntity}', [CustomerLocationCompanyController::class, 'destroy']);

        Route::get('my-companies', [ExpertCompanyController::class, 'index']);
        Route::post('my-companies', [ExpertCompanyController::class, 'store']);
        Route::patch('my-companies/{businessEntity}', [ExpertCompanyController::class, 'update']);
        // pktakip firma silme: yalnızca verisi olmayan firma (önce özet; verisiz lokasyon bağlantıları birlikte kalkar).
        Route::get('my-companies/{businessEntity}/delete-summary', [PkCompanyDeletionController::class, 'summary']);
        Route::delete('my-companies/{businessEntity}', [PkCompanyDeletionController::class, 'destroy']);
        Route::get('my-workplaces', [ExpertCompanyController::class, 'workplaces']);
        // pktakip: üstteki Organizasyon kutusu, bireysel uzman (OSGB / kurumsal yönetici pk-account/organizations kullanır).
        Route::get('pk-expert/organizations', PkExpertOrganizationController::class);
        // pktakip: Kullanıcı Profili sayfası (bütün pktakip hesapları; her kullanıcı kendi bilgisi).
        Route::get('pk-profile', [PkUserProfileController::class, 'show']);
        Route::patch('pk-profile', [PkUserProfileController::class, 'update']);
        // İşyeri ekleme: seçilen müşteride gösterilecek firmalar (başka müşterilerin firmaları gizlenir).
        Route::get('customers/{customer}/companies', [ExpertCompanyController::class, 'customerCompanies']);
        Route::get('customer-company-counts', [ExpertCompanyController::class, 'customerCompanyCounts']);
        Route::get('nace-hazard-classes', [ExpertCompanyController::class, 'naceHazardClasses']);

        Route::get('equipment-catalog', PeriodicEquipmentCatalogController::class);

        // Ekipmanlar ekranı: periyodik kontrole tabi ekipmanlar ve kontrol kayıtları.
        // pktakip tesisatları (şimdilik Yangın Tesisatı): ekipmanlardan ayrı.
        Route::get('pk-installation-catalog', [PkInstallationController::class, 'catalog']);
        Route::get('pk-installations', [PkInstallationController::class, 'index']);
        Route::post('pk-installations', [PkInstallationController::class, 'store']);
        Route::post('pk-installations/report-analysis', [PkInstallationController::class, 'analyzeReport'])->middleware(EnsurePkReadCredits::class . ':installation');
        Route::post('pk-installations/reports', [PkInstallationController::class, 'storeReport']);
        Route::get('pk-installations/{pkInstallation}', [PkInstallationController::class, 'show']);
        Route::patch('pk-installations/{pkInstallation}', [PkInstallationController::class, 'update']);
        Route::delete('pk-installations/{pkInstallation}', [PkInstallationController::class, 'destroy']);
        Route::post('pk-installations/{pkInstallation}/pending', [PkInstallationController::class, 'storePending']);
        // Elektrik İç Tesisatı: kendi yapay zeka okuması ve kontrol kaydı; rapordaki ekipmanlar Ekipmanlar'a eklenmez.
        Route::post('pk-installations/electrical-reports', [PkElectricalReportController::class, 'store']);
        Route::post('pk-installations/{pkInstallation}/electrical-analysis', [PkElectricalReportController::class, 'analyze'])->middleware(EnsurePkReadCredits::class . ':installation');
        Route::get('pk-installations/{pkInstallation}/electrical-systems', [PkElectricalReportController::class, 'systems']);
        // Analiz geçmişi (Ayarlar): yapay zeka ile yapılan her rapor okuması.
        Route::get('pk-analysis-history', [PkReportAnalysisHistoryController::class, 'index']);
        Route::get('pk-analysis-history/{analysis}', [PkReportAnalysisHistoryController::class, 'show']);
        Route::get('pk-analysis-history/{analysis}/file', [PkReportAnalysisHistoryController::class, 'file']);
        Route::get('pk-installations/{pkInstallation}/reports/{pkInstallationReport}/file', [PkInstallationController::class, 'downloadReport']);
        // Kontrol geçmişi (bütün tesisatlar): raporun yapay zeka okuması; satır açılınca.
        Route::get('pk-installations/{pkInstallation}/reports/{pkInstallationReport}/analysis', [PkInstallationReportAnalysisController::class, 'show']);
        Route::delete('pk-installations/{pkInstallation}/reports/{pkInstallationReport}', [PkInstallationController::class, 'destroyReport']);
        Route::get('pk-equipment', [PkEquipmentController::class, 'index']);
        Route::post('pk-equipment', [PkEquipmentController::class, 'store']);
        Route::post('pk-equipment/bulk-delete', [PkEquipmentController::class, 'bulkDestroy']);
        Route::post('pk-equipment/bulk-deactivate', [PkEquipmentController::class, 'bulkDeactivate']);
        Route::post('pk-equipment/bulk-activate', [PkEquipmentController::class, 'bulkActivate']);
        // Genel bakış ve durum raporu.
        Route::get('pk-dashboard', [PkDashboardController::class, 'overview']);
        Route::get('pk-dashboard/report', [PkDashboardController::class, 'report']);
        Route::get('pk-dashboard/due', [PkDashboardController::class, 'due']);
        Route::get('pk-dashboard/types', [PkDashboardController::class, 'types']);
        // Olası idari para cezası (6331 26/1-n, 2026): seçili işyeri; işyerlerinin çalışan sayısı aralığı.
        Route::get('pk-dashboard/fines', [PkFineController::class, 'show']);
        Route::get('pk-workplace-employee-bands', [PkFineController::class, 'bands']);
        Route::post('pk-workplace-employee-bands/{workplace}', [PkFineController::class, 'setBand'])->whereNumber('workplace');
        // Tüp kontrol formları (toplu rapor).
        Route::get('pk-bulk-reports', [PkBulkReportController::class, 'index']);
        Route::post('pk-bulk-reports', [PkBulkReportController::class, 'store']);
        Route::get('pk-bulk-reports/{pkBulkReport}', [PkBulkReportController::class, 'show']);
        Route::get('pk-bulk-reports/{pkBulkReport}/file', [PkBulkReportController::class, 'file']);
        Route::delete('pk-bulk-reports/{pkBulkReport}', [PkBulkReportController::class, 'destroy']);
        // Tüp formu eşleştirme: eşleşmeyen satırlar eşleştirme bekler; sonradan mevcut tüp / yeni tüp / yok say, tüp taşıma.
        Route::post('pk-bulk-report-matches', [PkBulkReportMatchController::class, 'store']);
        Route::get('pk-bulk-report-matches/pending-counts', [PkBulkReportMatchController::class, 'pendingCounts']);
        Route::get('pk-bulk-report-matches/board', [PkBulkReportMatchController::class, 'board']);
        Route::post('pk-bulk-report-matches/board/match', [PkBulkReportMatchController::class, 'boardMatch']);
        Route::post('pk-bulk-report-matches/board/add', [PkBulkReportMatchController::class, 'boardAdd']);
        Route::get('pk-bulk-report-matches/scopes', [PkBulkReportMatchController::class, 'scopes']);
        Route::post('pk-bulk-report-matches/{pkBulkReport}/scope', [PkBulkReportMatchController::class, 'setScope']);
        Route::get('pk-bulk-report-matches/{pkBulkReport}', [PkBulkReportMatchController::class, 'matching']);
        Route::post('pk-bulk-report-matches/{pkBulkReport}/rows/{pendingRow}/match', [PkBulkReportMatchController::class, 'match']);
        Route::post('pk-bulk-report-matches/{pkBulkReport}/rows/add', [PkBulkReportMatchController::class, 'add']);
        Route::post('pk-bulk-report-matches/{pkBulkReport}/rows/skip', [PkBulkReportMatchController::class, 'skip']);
        Route::post('pk-bulk-report-matches/{pkBulkReport}/inspections/{pkInspection}/move', [PkBulkReportMatchController::class, 'move']);
        // Toplu rapor yükleme (raf, transpalet): dosya daha önce yüklendi mi (yapay zekaya gitmeden). Okuma/kayıt mevcut uçlarla.
        // pktakip işyeri adı (firmanın lokasyondaki kaydının adı) ve aynı firmanın lokasyondaki ek işyeri.
        Route::get('pk-workplace-names', [PkWorkplaceNameController::class, 'index']);
        Route::post('pk-workplace-names/{workplace}', [PkWorkplaceNameController::class, 'update'])->whereNumber('workplace');
        Route::post('pk-workplaces/additional', [PkWorkplaceNameController::class, 'storeAdditional'])->middleware(EnsurePkWorkplaceLimit::class);
        // pktakip alanları: lokasyonun içindeki operasyonel / ortak alanlar, alan türleri, ekipmana ve tesisata alan seçimi.
        Route::get('pk-area-types', [PkAreaController::class, 'types']);
        Route::post('pk-area-types', [PkAreaController::class, 'storeType']);
        Route::get('pk-areas', [PkAreaController::class, 'index']);
        Route::get('pk-areas/assignments', [PkAreaController::class, 'assignments']);
        // Operasyonel birimler: işyerinin içinde ayrı yönetilen birimler (kullandığı alanlarla) ve ekipmana birim seçimi.
        Route::get('pk-units', [PkOperationalUnitController::class, 'index']);
        Route::get('pk-units/assignments', [PkOperationalUnitController::class, 'assignments']);
        Route::post('pk-units', [PkOperationalUnitController::class, 'store']);
        Route::patch('pk-units/{pkOperationalUnit}', [PkOperationalUnitController::class, 'update']);
        Route::delete('pk-units/{pkOperationalUnit}', [PkOperationalUnitController::class, 'destroy']);
        Route::post('pk-equipment/{pkEquipment}/unit', [PkOperationalUnitController::class, 'equipmentUnit']);
        Route::post('pk-areas', [PkAreaController::class, 'store']);
        Route::patch('pk-areas/{pkArea}', [PkAreaController::class, 'update']);
        Route::delete('pk-areas/{pkArea}', [PkAreaController::class, 'destroy']);
        Route::post('pk-equipment/{pkEquipment}/area', [PkAreaController::class, 'equipmentArea']);
        Route::post('pk-installations/{pkInstallation}/area', [PkAreaController::class, 'installationArea']);
        // pktakip paket ve kredi: "Paketim" ve Analiz geçmişi → Kredi hareketleri.
        Route::get('pk-billing', [PkBillingController::class, 'status']);
        Route::get('pk-billing/entries', [PkBillingController::class, 'entries']);
        // pktakip uygulama içi satın alma (yalnız ödeme yapabilen: bireysel uzman ya da hesap yöneticisi).
        Route::get('pk-billing/profile', [PkBillingProfileController::class, 'show']);
        Route::put('pk-billing/profile', [PkBillingProfileController::class, 'update']);
        Route::get('pk-billing/packages', [PkBillingProfileController::class, 'packages']);
        Route::get('pk-billing/orders', [PkBillingProfileController::class, 'orders']);
        Route::post('pk-billing/paytr/start', [PkBillingProfileController::class, 'paytrStart'])->middleware('throttle:5,1');
        Route::post('pk-bulk-analysis/duplicates', [PkBulkAnalysisController::class, 'duplicates']);
        Route::post('pk-bulk-analysis/reuse', [PkBulkAnalysisController::class, 'reuse']);
        Route::post('pk-bulk-analysis/{analysisId}/preview', [PkBulkAnalysisController::class, 'preview']);
        Route::post('pk-equipment/report-analysis', [PkEquipmentController::class, 'analyzeNewReport'])->middleware(EnsurePkReadCredits::class . ':equipment');
        Route::post('pk-equipment/report-analysis/{analysisId}/draft', [PkEquipmentController::class, 'previewDraft']);
        Route::post('pk-equipment/from-report', [PkEquipmentController::class, 'storeFromReport']);
        Route::get('pk-equipment/{pkEquipment}', [PkEquipmentController::class, 'show']);
        Route::patch('pk-equipment/{pkEquipment}', [PkEquipmentController::class, 'update']);
        Route::delete('pk-equipment/{pkEquipment}', [PkEquipmentController::class, 'destroy']);
        Route::post('pk-equipment/{pkEquipment}/inspections', [PkEquipmentController::class, 'storeInspection']);
        Route::get('pk-equipment/{pkEquipment}/inspections/{pkInspection}/report', [PkEquipmentController::class, 'downloadReport']);
        Route::patch('pk-equipment/{pkEquipment}/inspections/{pkInspection}', [PkEquipmentController::class, 'updateInspection']);
        Route::delete('pk-equipment/{pkEquipment}/inspections/{pkInspection}', [PkEquipmentController::class, 'destroyInspection']);
        Route::post('pk-equipment/{pkEquipment}/inspections/{pkInspection}/spec-requests', [PkEquipmentController::class, 'requestSpec']);
        Route::post('pk-equipment/{pkEquipment}/report-analysis', [PkEquipmentController::class, 'analyzeReport'])->middleware(EnsurePkReadCredits::class . ':equipment');
        Route::post('pk-equipment/{pkEquipment}/report-analysis/{analysisId}', [PkEquipmentController::class, 'rebindAnalysis']);
        Route::post('pk-equipment/{pkEquipment}/properties', [PkEquipmentController::class, 'correctProperty']);
        Route::delete('pk-equipment/{pkEquipment}/properties/{key}', [PkEquipmentController::class, 'removeProperty']);
        // Ayarlar → Yapay zeka: rapor okuyan istemci, modeller, API anahtarları (şimdilik tüm uzmanlar; ileride süper admin).
        Route::get('pk-ai-settings', [PkAiSettingsController::class, 'show']);
        Route::patch('pk-ai-settings', [PkAiSettingsController::class, 'update']);
        Route::get('pk-catalog-requests', [PeriodicEquipmentSpecRequestController::class, 'index']);
        Route::post('pk-catalog-requests/{specRequest}/approve', [PeriodicEquipmentSpecRequestController::class, 'approve']);
        Route::post('pk-catalog-requests/{specRequest}/reject', [PeriodicEquipmentSpecRequestController::class, 'reject']);
        // Tesisat raporunda geçip katalogda olmayan sistem talepleri.
        Route::get('pk-installation-system-requests', [PkInstallationSystemRequestController::class, 'index']);
        Route::post('pk-installation-system-requests/{systemRequest}/approve', [PkInstallationSystemRequestController::class, 'approve']);
        Route::post('pk-installation-system-requests/{systemRequest}/reject', [PkInstallationSystemRequestController::class, 'reject']);
        Route::post('pk-equipment/{pkEquipment}/photo', [PkEquipmentController::class, 'storePhoto']);
        Route::delete('pk-equipment/{pkEquipment}/photo', [PkEquipmentController::class, 'destroyPhoto']);

        // Test ekranı: yeni rapor algılaması (kriterler hariç) - fixture listele / göster / yeni analiz.
        Route::get('pk-report-analyses', [PkReportAnalysisTestController::class, 'index']);
        Route::get('pk-report-analyses/{fixtureId}', [PkReportAnalysisTestController::class, 'show']);
        Route::post('pk-report-analyses', [PkReportAnalysisTestController::class, 'store']);
        // Test sayfası: elektrik iç tesisatı raporu (elektriğin kendi talimatıyla).
        Route::post('pk-report-analyses/electrical', [PkReportAnalysisTestController::class, 'storeElectrical']);
        Route::post('pk-report-analyses/{fixtureId}/tables', [PkReportAnalysisTestController::class, 'rereadTables']);
        // Test sayfası denemesi: tek ekipman raporu kısa talimatla (tür seçilir, metin pdfium).
        Route::post('pk-report-analyses/short', [PkShortPromptTestController::class, 'store']);
        // Müşteri türü (kurumsal / şahıs / kamu): OSGB ve bireysel uzman; "Lokasyona Firma Ata" sihirbazı soruyu buna göre sorar.
        Route::get('pk-customer-types', [PkCustomerTypeController::class, 'index']);
        Route::patch('pk-customer-types/{customer}', [PkCustomerTypeController::class, 'update'])->whereNumber('customer');
        // Bulgu Takip (2026-11-12): raporlardaki bulguların takibi.
        Route::get('pk-findings', [\App\Http\Controllers\PkFindingController::class, 'index']);
        Route::get('pk-findings/count', [\App\Http\Controllers\PkFindingController::class, 'count']);
        Route::get('pk-findings/responsibles', [\App\Http\Controllers\PkFindingController::class, 'responsibles']);
        Route::get('pk-findings/rechecks', [\App\Http\Controllers\PkFindingController::class, 'rechecks']);
        Route::get('pk-findings/{pkFinding}', [\App\Http\Controllers\PkFindingController::class, 'show'])->whereNumber('pkFinding');
        Route::patch('pk-findings/{pkFinding}', [\App\Http\Controllers\PkFindingController::class, 'update'])->whereNumber('pkFinding');
        Route::post('pk-findings/{pkFinding}/notes', [\App\Http\Controllers\PkFindingController::class, 'note'])->whereNumber('pkFinding');
        Route::post('pk-findings/{pkFinding}/files', [\App\Http\Controllers\PkFindingController::class, 'storeFile'])->whereNumber('pkFinding');
        Route::get('pk-findings/{pkFinding}/files/{event}', [\App\Http\Controllers\PkFindingController::class, 'file'])->whereNumber(['pkFinding', 'event']);
        Route::post('pk-findings/{pkFinding}/close', [\App\Http\Controllers\PkFindingController::class, 'close'])->whereNumber('pkFinding');
        Route::post('pk-findings/{pkFinding}/reopen', [\App\Http\Controllers\PkFindingController::class, 'reopen'])->whereNumber('pkFinding');
        Route::post('pk-findings/{pkFinding}/reject-suggestion', [\App\Http\Controllers\PkFindingController::class, 'rejectSuggestion'])->whereNumber('pkFinding');
        // Panel bildirimleri (2026-11-15): pk:notifications-generate üretir; yalnız kullanıcının kendi bildirimleri.
        Route::get('pk-notifications', [\App\Http\Controllers\PkNotificationController::class, 'index']);
        Route::post('pk-notifications/read-all', [\App\Http\Controllers\PkNotificationController::class, 'readAll']);
        Route::post('pk-notifications/{notification}/read', [\App\Http\Controllers\PkNotificationController::class, 'read'])->whereNumber('notification');
        // Kontrol planlama (2026-11-15): lokasyonda planlanan kontrol günleri.
        Route::get('pk-control-plans', [\App\Http\Controllers\PkControlPlanController::class, 'index']);
        Route::post('pk-control-plans', [\App\Http\Controllers\PkControlPlanController::class, 'store']);
        Route::patch('pk-control-plans/{pkControlPlan}', [\App\Http\Controllers\PkControlPlanController::class, 'update'])->whereNumber('pkControlPlan');
        Route::delete('pk-control-plans/{pkControlPlan}', [\App\Http\Controllers\PkControlPlanController::class, 'destroy'])->whereNumber('pkControlPlan');
    });

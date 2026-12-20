<?php

namespace Tests\Unit;

use App\Enums\UserRole;
use App\Http\Controllers\Owner\DownloadReportController;
use App\Http\Requests\Owner\DownloadReportRequest;
use App\Models\User;
use App\Services\Owner\DownloadReportService;
use Mockery;
use Illuminate\Foundation\Testing\TestCase;

class Bug0304VerificationTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_bug03_preview_returns_inline_pdf_for_owner(): void
    {
        $service = Mockery::mock(DownloadReportService::class);
        $service->shouldReceive('generatePdfReport')
            ->once()
            ->with([
                'bulan' => 12,
                'tahun' => 2026,
                't' => 'owner-token',
            ])
            ->andReturn([
                'content' => '%PDF-1.4-mock',
                'headers' => [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'attachment; filename="laporan-bulanan-12-2026.pdf"',
                ],
            ]);

        $owner = new User();
        $owner->role = UserRole::OWNER->value;

        $request = Mockery::mock(DownloadReportRequest::class)->makePartial();
        $request->shouldReceive('user')->andReturn($owner);
        $request->shouldReceive('validated')->andReturn([
            'bulan' => 12,
            'tahun' => 2026,
            't' => 'owner-token',
        ]);

        $controller = new DownloadReportController($service);
        $response = $controller->preview($request);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('%PDF-1.4-mock', $response->getContent());
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertSame(
            'inline; filename="laporan-bulanan-12-2026.pdf"',
            $response->headers->get('Content-Disposition')
        );
    }

    public function test_bug03_preview_forbids_non_owner_user(): void
    {
        $service = Mockery::mock(DownloadReportService::class);
        $service->shouldNotReceive('generatePdfReport');

        $worker = new User();
        $worker->role = UserRole::WORKER->value;

        $request = Mockery::mock(DownloadReportRequest::class)->makePartial();
        $request->shouldReceive('user')->andReturn($worker);

        $controller = new DownloadReportController($service);
        $response = $controller->preview($request);

        $this->assertSame(403, $response->getStatusCode());
    }

    public function test_bug04_composer_and_service_test_are_php83_compatible(): void
    {
        $composerJson = json_decode(file_get_contents(base_path('composer.json')), true);
        $this->assertSame('^7.0 || ^8.0', $composerJson['require']['symfony/http-client']);

        $composerLock = file_get_contents(base_path('composer.lock'));
        $this->assertDoesNotMatchRegularExpression('/"php"\s*:\s*">=8\.4/', $composerLock);

        $testFile = file_get_contents(base_path('tests/Unit/Services/Owner/DownloadReportServiceTest.php'));
        $this->assertDoesNotMatchRegularExpression('/(?<!\()new DownloadReportService\([^)]+\)->/', $testFile);
    }
}

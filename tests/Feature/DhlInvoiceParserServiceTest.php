<?php

namespace Tests\Feature;

use App\Services\DhlInvoiceParserService;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class DhlInvoiceParserServiceTest extends TestCase
{
    public function test_it_parses_dhl_invoice_pdf(): void
    {
        $data = app(DhlInvoiceParserService::class)->parse(base_path('test_file/13958-S-LM-2026-19 - kopie.pdf'));

        $this->assertSame(19, $data['week_number']);
        $this->assertSame(2026, $data['year']);

        $driver = collect($data['drivers'])->firstWhere('employee_number', '817893');
        $brezonDriver = collect($data['drivers'])->firstWhere('employee_number', '824171');

        $this->assertSame('BRE', $driver['hub_code']);
        $this->assertSame('BREPAK', $driver['raw_type']);
        $this->assertSame('STOPS', $driver['type']);
        $this->assertSame('Mosaab El Fallouchi', $driver['name']);
        $this->assertSame([
            'date' => '05-05-2026',
            'ma_vr' => 207,
            'za' => 0,
            'zo' => 0,
        ], $driver['rows'][0]);
        $this->assertSame([
            'date' => '09-05-2026',
            'ma_vr' => 0,
            'za' => 160,
            'zo' => 0,
        ], $driver['rows'][4]);
        $this->assertSame([
            'ma_vr' => 730,
            'za' => 160,
            'zo' => 0,
            'total' => 890,
        ], $driver['totals']);

        $this->assertSame('BRE', $brezonDriver['hub_code']);
        $this->assertSame('BREZON', $brezonDriver['raw_type']);
        $this->assertSame('HOURS', $brezonDriver['type']);
        $this->assertSame('Wilco Maas', $brezonDriver['name']);
        $this->assertSame([
            'date' => '10-05-2026',
            'ma_vr' => '00:00',
            'za' => '00:00',
            'zo' => '03:16',
            'uren_ma_vr' => '00:00',
            'uren_za' => '00:00',
            'uren_zo' => '03:16',
            'uren' => '03:16',
            'zondag_uren' => '03:16',
        ], $brezonDriver['rows'][0]);
        $this->assertSame([
            'ma_vr' => '00:00',
            'za' => '00:00',
            'zo' => '03:16',
        ], $brezonDriver['totals']);
        $this->assertSame([
            'ma_vr' => 4067,
            'za' => 671,
            'zo' => 0,
            'total' => 4738,
        ], $data['grand_totals']);
        $this->assertSame([
            'ma_vr' => '00:00',
            'za' => '00:00',
            'zo' => '03:16',
        ], $data['grand_time_totals']);
    }

    public function test_it_parses_brepak_specialized_as_hours(): void
    {
        $service = app(DhlInvoiceParserService::class);
        $reflection = new \ReflectionClass($service);
        $method = $reflection->getMethod('parseDrivers');
        $method->setAccessible(true);

        $drivers = $method->invoke($service, implode("\n", [
            'Specificatie ritten gereden door VM - MAAS, WILCO (824171) op BREPAK (Specialized)',
            'Datum uren p/u (€ ) bedrag (€ )',
            '30-03-2026 01:20 33,53 44,71',
            'Appendix: Ritgegevens',
            '30-03-2026 824171 PAK 1000 1 0',
        ]));

        $this->assertCount(1, $drivers);
        $this->assertSame('VM', $drivers[0]['company']);
        $this->assertSame('BRE', $drivers[0]['hub_code']);
        $this->assertSame('BREPAK (Specialized)', $drivers[0]['raw_type']);
        $this->assertSame('HOURS_SPECIALIZED', $drivers[0]['type']);
        $this->assertSame('Wilco Maas', $drivers[0]['name']);
        $this->assertSame([
            'date' => '30-03-2026',
            'ma_vr' => '01:20',
            'za' => '00:00',
            'zo' => '00:00',
            'uren_ma_vr' => '01:20',
            'uren_za' => '00:00',
            'uren_zo' => '00:00',
            'uren' => '01:20',
            'zondag_uren' => null,
        ], $drivers[0]['rows'][0]);
        $this->assertSame([
            'ma_vr' => '01:20',
            'za' => '00:00',
            'zo' => '00:00',
        ], $drivers[0]['totals']);
    }

    public function test_it_detects_dynamic_dhl_locations(): void
    {
        $service = app(DhlInvoiceParserService::class);
        $reflection = new \ReflectionClass($service);
        $method = $reflection->getMethod('parseDrivers');
        $method->setAccessible(true);

        $drivers = $method->invoke($service, implode("\n", [
            'Specificatie ritten gereden door VM - DRIVER, ONE (111111) op AMSPAK',
            'Datum Postwijk Stops plan/succes',
            '01-04-2026 1000 220 / 207',
            'Specificatie ritten gereden door VM - DRIVER, TWO (222222) op RTMZON',
            'Datum uren p/u (€ ) zondag uren zon/feest p/u (€ ) bedrag (€ )',
            '05-04-2026 03:16 35,16 03:16 15,24 164,64',
            'Specificatie ritten gereden door VM - DRIVER, THREE (333333) op UTRPAK (Specialized)',
            'Datum uren p/u (€ ) bedrag (€ )',
            '06-04-2026 01:20 33,53 44,71',
            'Appendix: Ritgegevens',
        ]));

        $this->assertSame([
            'company' => 'VM',
            'hub_code' => 'AMS',
            'raw_type' => 'AMSPAK',
            'type' => 'STOPS',
        ], array_intersect_key($drivers[0], array_flip(['company', 'hub_code', 'raw_type', 'type'])));

        $this->assertSame([
            'company' => 'VM',
            'hub_code' => 'RTM',
            'raw_type' => 'RTMZON',
            'type' => 'HOURS',
        ], array_intersect_key($drivers[1], array_flip(['company', 'hub_code', 'raw_type', 'type'])));

        $this->assertSame([
            'company' => 'VM',
            'hub_code' => 'UTR',
            'raw_type' => 'UTRPAK (Specialized)',
            'type' => 'HOURS_SPECIALIZED',
        ], array_intersect_key($drivers[2], array_flip(['company', 'hub_code', 'raw_type', 'type'])));
    }

    public function test_it_detects_old_dhl_header_format(): void
    {
        Log::spy();

        $service = app(DhlInvoiceParserService::class);
        $reflection = new \ReflectionClass($service);
        $method = $reflection->getMethod('parseDrivers');
        $method->setAccessible(true);

        $drivers = $method->invoke($service, implode("\n", [
            'Specificatie ritten gereden door VM - BEKKER, SVEN (825248) op BREPAK',
            'Datum Postwijk Stops plan/succes',
            '01-04-2026 1000 220 / 207',
            'Appendix: Ritgegevens',
        ]));

        $this->assertCount(1, $drivers);
        $this->assertSame([
            'company' => 'VM',
            'driver' => 'Sven Bekker',
            'employee_number' => '825248',
            'raw_type' => 'BREPAK',
        ], [
            'company' => $drivers[0]['company'],
            'driver' => $drivers[0]['name'],
            'employee_number' => $drivers[0]['employee_number'],
            'raw_type' => $drivers[0]['raw_type'],
        ]);

        Log::shouldHaveReceived('debug')
            ->with('Detected DHL header format', [
                'format' => 'A',
            ])
            ->once();
    }

    public function test_it_detects_new_dhl_header_format(): void
    {
        Log::spy();

        $service = app(DhlInvoiceParserService::class);
        $reflection = new \ReflectionClass($service);
        $method = $reflection->getMethod('parseDrivers');
        $method->setAccessible(true);

        $drivers = $method->invoke($service, implode("\n", [
            'Specificatie BREPAK door VM - BEKKER, SVEN (825248)',
            'Datum Postwijk Stops plan/succes',
            '01-04-2026 1000 220 / 207',
            'Appendix: Ritgegevens',
        ]));

        $this->assertCount(1, $drivers);
        $this->assertSame([
            'company' => 'VM',
            'driver' => 'Sven Bekker',
            'employee_number' => '825248',
            'raw_type' => 'BREPAK',
        ], [
            'company' => $drivers[0]['company'],
            'driver' => $drivers[0]['name'],
            'employee_number' => $drivers[0]['employee_number'],
            'raw_type' => $drivers[0]['raw_type'],
        ]);

        Log::shouldHaveReceived('debug')
            ->with('Detected DHL header format', [
                'format' => 'B',
            ])
            ->once();
    }

    public function test_it_parses_header_without_company_or_comma_name(): void
    {
        Log::spy();

        $service = app(DhlInvoiceParserService::class);
        $reflection = new \ReflectionClass($service);
        $method = $reflection->getMethod('parseDrivers');
        $method->setAccessible(true);

        $drivers = $method->invoke($service, implode("\n", [
            'Specificatie BREPAK door Adham Jabbour (827392)',
            'Datum postwijk stops plan/succes',
            '07-12-2026 4826 12 / 12',
            'Specificatie BREZON door Wilco Maas (827388)',
            'Datum uren p/u (EUR) zondag uren zon/feest p/u (EUR) bedrag (EUR)',
            '13-12-2026 03:10 35,16 03:10 15,24 159,60',
            'Appendix: Ritgegevens',
        ]));

        $this->assertCount(2, $drivers);
        $this->assertSame([
            'company' => '',
            'name' => 'Adham Jabbour',
            'employee_number' => '827392',
            'raw_type' => 'BREPAK',
            'type' => 'STOPS',
        ], [
            'company' => $drivers[0]['company'],
            'name' => $drivers[0]['name'],
            'employee_number' => $drivers[0]['employee_number'],
            'raw_type' => $drivers[0]['raw_type'],
            'type' => $drivers[0]['type'],
        ]);
        $this->assertSame([
            'date' => '07-12-2026',
            'ma_vr' => 12,
            'za' => 0,
            'zo' => 0,
        ], $drivers[0]['rows'][0]);
        $this->assertSame([
            'company' => '',
            'name' => 'Wilco Maas',
            'employee_number' => '827388',
            'raw_type' => 'BREZON',
            'type' => 'HOURS',
        ], [
            'company' => $drivers[1]['company'],
            'name' => $drivers[1]['name'],
            'employee_number' => $drivers[1]['employee_number'],
            'raw_type' => $drivers[1]['raw_type'],
            'type' => $drivers[1]['type'],
        ]);
        $this->assertSame('03:10', $drivers[1]['rows'][0]['zo']);
        $this->assertSame('00:00', $drivers[1]['rows'][0]['ma_vr']);
        $this->assertSame('00:00', $drivers[1]['rows'][0]['za']);
        $this->assertSame([
            'ma_vr' => '00:00',
            'za' => '00:00',
            'zo' => '03:10',
        ], $drivers[1]['totals']);

        Log::shouldHaveReceived('debug')
            ->with('Detected DHL header format', [
                'format' => 'C',
            ])
            ->once();
    }

    public function test_it_keeps_next_driver_name_when_header_has_two_employee_numbers(): void
    {
        $service = app(DhlInvoiceParserService::class);
        $reflection = new \ReflectionClass($service);
        $method = $reflection->getMethod('parseDrivers');
        $method->setAccessible(true);

        $drivers = $method->invoke($service, implode("\n", [
            'Specificatie BREPAK door Aadil Shah (882465, 822154)',
            'Datum postwijk stops plan/succes',
            '07-12-2026 4841 151 / 143',
            'Specificatie BREPAK door Abdallah Nuur (829123)',
            'Datum postwijk stops plan/succes',
            '07-12-2026 4817 70 / 70',
            'Appendix: Ritgegevens',
        ]));

        $this->assertCount(2, $drivers);
        $this->assertSame('Aadil Shah', $drivers[0]['name']);
        $this->assertSame('882465, 822154', $drivers[0]['employee_number']);
        $this->assertSame(143, $drivers[0]['totals']['total']);
        $this->assertSame('Abdallah Nuur', $drivers[1]['name']);
        $this->assertSame('829123', $drivers[1]['employee_number']);
        $this->assertSame(70, $drivers[1]['totals']['total']);
        $this->assertStringNotContainsString('Specificatie', $drivers[0]['name']);
        $this->assertStringNotContainsString('Datum', $drivers[0]['name']);
    }

    public function test_new_dhl_header_format_keeps_supported_types_and_company_names(): void
    {
        $service = app(DhlInvoiceParserService::class);
        $reflection = new \ReflectionClass($service);
        $method = $reflection->getMethod('parseDrivers');
        $method->setAccessible(true);

        $drivers = $method->invoke($service, implode("\n", [
            'Specificatie AMSPAK door WBG - DRIVER, ONE (111111)',
            'Datum Postwijk Stops plan/succes',
            '01-04-2026 1000 220 / 207',
            'Specificatie RTMZON door MDN Transport - DRIVER, TWO (222222)',
            'Datum uren p/u (EUR) zondag uren zon/feest p/u (EUR) bedrag (EUR)',
            '05-04-2026 03:16 35,16 03:16 15,24 164,64',
            'Specificatie UTRPAK (Specialized) door ATD Transport - DRIVER, THREE (333333)',
            'Datum uren p/u (EUR) bedrag (EUR)',
            '06-04-2026 01:20 33,53 44,71',
            'Specificatie NCC door Any Other Company - DRIVER, NCC (999999)',
            'Gereden ritten op NCC',
            '07-04-2026 1000 999 / 999',
            'Appendix: Ritgegevens',
        ]));

        $this->assertCount(3, $drivers);
        $this->assertSame(['WBG', 'MDN Transport', 'ATD Transport'], array_column($drivers, 'company'));
        $this->assertSame(['AMSPAK', 'RTMZON', 'UTRPAK (Specialized)'], array_column($drivers, 'raw_type'));
        $this->assertSame(['STOPS', 'HOURS', 'HOURS_SPECIALIZED'], array_column($drivers, 'type'));
        $this->assertNotContains('999999', array_column($drivers, 'employee_number'));
    }

    public function test_it_reports_unsupported_dhl_header_format(): void
    {
        $service = app(DhlInvoiceParserService::class);
        $reflection = new \ReflectionClass($service);
        $method = $reflection->getMethod('parseDrivers');
        $method->setAccessible(true);

        $this->expectExceptionMessage('Geen ondersteund DHL-factuurformaat gevonden.');

        $method->invoke($service, implode("\n", [
            'Specificatie zonder ondersteund formaat',
            'Datum Postwijk Stops plan/succes',
            '01-04-2026 1000 220 / 207',
        ]));
    }

    public function test_it_detects_arbitrary_company_names(): void
    {
        Log::spy();

        $service = app(DhlInvoiceParserService::class);
        $reflection = new \ReflectionClass($service);
        $method = $reflection->getMethod('parseDrivers');
        $method->setAccessible(true);

        $drivers = $method->invoke($service, implode("\n", [
            'Specificatie ritten gereden door ABC - SHAH, AADIL (822088) op AMSPAK',
            'Datum Postwijk Stops plan/succes',
            '01-04-2026 1000 220 / 207',
            'Specificatie ritten gereden door Transportbedrijf XYZ - MAAS, WILCO (824171) op RTMZON',
            'Datum uren p/u (â‚¬ ) zondag uren zon/feest p/u (â‚¬ ) bedrag (â‚¬ )',
            '05-04-2026 03:16 35,16 03:16 15,24 164,64',
            'Specificatie ritten gereden door VervoersMeesters - MAAS, WILCO (824172) op UTRPAK (Specialized)',
            'Datum uren p/u (â‚¬ ) bedrag (â‚¬ )',
            '06-04-2026 01:20 33,53 44,71',
            'Specificatie ritten gereden door Test Company - TEST, DRIVER (123456) op NCC',
            'Gereden ritten op NCC',
            '07-04-2026 1000 999 / 999',
            'Appendix: Ritgegevens',
        ]));

        $this->assertCount(3, $drivers);
        $this->assertSame(['ABC', 'Transportbedrijf XYZ', 'VervoersMeesters'], array_column($drivers, 'company'));
        $this->assertSame(['AMSPAK', 'RTMZON', 'UTRPAK (Specialized)'], array_column($drivers, 'raw_type'));
        $this->assertSame(['STOPS', 'HOURS', 'HOURS_SPECIALIZED'], array_column($drivers, 'type'));
        $this->assertNotContains('123456', array_column($drivers, 'employee_number'));

        Log::shouldHaveReceived('debug')
            ->with('DHL specification block detected', [
                'company' => 'Transportbedrijf XYZ',
                'driver' => 'MAAS, WILCO',
                'employee_number' => '824171',
                'raw_type' => 'RTMZON',
            ])
            ->once();

        Log::shouldHaveReceived('debug')
            ->with('DHL normalized type detected', [
                'raw_type' => 'RTMZON',
                'hub_code' => 'RTM',
                'normalized_type' => 'HOURS',
            ])
            ->once();
    }

    public function test_it_skips_ncc_driver_blocks(): void
    {
        Log::spy();

        $service = app(DhlInvoiceParserService::class);
        $reflection = new \ReflectionClass($service);
        $method = $reflection->getMethod('parseDrivers');
        $method->setAccessible(true);

        $drivers = $method->invoke($service, implode("\n", [
            'Specificatie ritten gereden door VM - DRIVER, NCC (999999) op NCC',
            'Gereden ritten op NCC',
            '01-04-2026 1000 999 / 999',
            'Specificatie ritten gereden door VM - DRIVER, ONE (111111) op AMSPAK',
            'Datum Postwijk Stops plan/succes',
            '01-04-2026 1000 220 / 207',
            'Appendix: Ritgegevens',
        ]));

        $this->assertCount(1, $drivers);
        $this->assertSame('VM', $drivers[0]['company']);
        $this->assertSame('111111', $drivers[0]['employee_number']);
        $this->assertSame('AMSPAK', $drivers[0]['raw_type']);
        $this->assertNotContains('NCC', array_column($drivers, 'raw_type'));
        $this->assertNotContains('IGNORE', array_column($drivers, 'type'));

        Log::shouldHaveReceived('debug')
            ->with('DHL NCC block skipped', [
                'raw_type' => 'NCC',
                'driver' => 'Ncc Driver',
            ])
            ->once();
    }

    public function test_it_skips_sections_containing_ncc(): void
    {
        $service = app(DhlInvoiceParserService::class);
        $reflection = new \ReflectionClass($service);
        $method = $reflection->getMethod('parseDrivers');
        $method->setAccessible(true);

        $drivers = $method->invoke($service, implode("\n", [
            'Specificatie ritten gereden door VM - DRIVER, NCC (999999) op AMSPAK',
            'Gereden ritten op NCC',
            '01-04-2026 1000 999 / 999',
            'Specificatie ritten gereden door VM - DRIVER, ONE (111111) op AMSPAK',
            'Datum Postwijk Stops plan/succes',
            '01-04-2026 1000 220 / 207',
            'Appendix: Ritgegevens',
        ]));

        $this->assertCount(1, $drivers);
        $this->assertSame('VM', $drivers[0]['company']);
        $this->assertSame('111111', $drivers[0]['employee_number']);
        $this->assertSame(207, $drivers[0]['totals']['total']);
    }
}

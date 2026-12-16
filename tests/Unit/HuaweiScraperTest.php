<?php

namespace Tests\Unit;

use App\Models\Olt;
use App\Scraper\Cli\CliSessionFactory;
use App\Scraper\Cli\SshCliSession;
use App\Scraper\Contracts\CliSession;
use App\Scraper\Exceptions\CommandRejectedException;
use App\Scraper\Exceptions\OltConnectionException;
use App\Scraper\Huawei\HuaweiMa5800Scraper;
use App\Scraper\Huawei\HuaweiParser;
use App\Scraper\Support\SerialNumber;
use Tests\TestCase;

class HuaweiScraperTest extends TestCase
{
    public function test_it_normalizes_huawei_serial_numbers(): void
    {
        $this->assertSame('485754430A1B2C3D', SerialNumber::normalize('HWTC-0A1B2C3D'));
        $this->assertSame('485754430A1B2C3D', SerialNumber::normalize('4857-5443-0a1b-2c3d'));
        $this->assertNull(SerialNumber::normalize('invalid'));
    }

    public function test_it_parses_ont_details_and_port_tables(): void
    {
        $parser = new HuaweiParser;
        $detail = $parser->parseOntDetail(
            "F/S/P : 0/1/0\nONT-ID : 5\nRun state : online\nSN : 485754430A1B2C3D (HWTC-0A1B2C3D)\n"
        );
        $rows = $parser->parseOntPortTable(
            "0/ 1/0  5  485754430A1B2C3D  active online normal match no\n"
        );

        $this->assertSame([0, 1, 0, 5], [
            $detail['frame'], $detail['slot'], $detail['port'], $detail['ont_id'],
        ]);
        $this->assertSame('online', $detail['run_state']);
        $this->assertSame('485754430A1B2C3D', $rows[0]['serial_number']);
        $this->assertSame('active', $rows[0]['control_flag']);
        $this->assertSame('online', $rows[0]['run_state']);
        $this->assertArrayNotHasKey('match_state', $rows[0]);
    }

    public function test_status_only_port_scan_executes_only_the_ont_status_command(): void
    {
        $session = new class implements CliSession
        {
            public array $commands = [];

            public function open(): void {}

            public function run(string $command, ?int $timeout = null): string
            {
                $this->commands[] = $command;

                return "In port 0/1/0, the total of ONTs are: 2, online: 1\n"
                    . "ONT  Run     Last                Last                Last\n"
                    . "ID   State   UpTime              DownTime            DownCause\n"
                    . "0    online  22-10-2026 10:28:46 22-10-2026 09:39:28 dying-gasp\n"
                    . "1    offline -                   -                   -\n"
                    . "ONT        SN        Type          Distance Rx/Tx power  Description\n"
                    . "0   485754430A1B2C3D EG8141H5         1235  -25.53/2.28  CUSTOMER-ONE\n"
                    . "1   485754430A1B2C3E EG8141H5         -     -/-          CUSTOMER-TWO\n";
            }

            public function close(): void {}
        };

        $result = (new HuaweiMa5800Scraper(new HuaweiParser))->scrapeAll($session, [
            'ports' => ['0/1/0'],
            'detail' => false,
            'model' => false,
        ]);

        $this->assertSame(['display ont info summary 0/1/0'], $session->commands);
        $this->assertSame('online', $result['onts'][0]['run_state']);
        $this->assertSame('485754430A1B2C3D', $result['onts'][0]['serial_number']);
        $this->assertSame('EG8141H5', $result['onts'][0]['ont_model']);
        $this->assertSame(1235, $result['onts'][0]['distance_m']);
        $this->assertSame('CUSTOMER-ONE', $result['onts'][0]['description']);
        $this->assertSame('485754430A1B2C3E', $result['onts'][1]['serial_number']);
        $this->assertSame('EG8141H5', $result['onts'][1]['ont_model']);
        $this->assertSame(-25.53, $result['onts'][0]['ont_rx_power_dbm']);
        $this->assertSame(2.28, $result['onts'][0]['ont_tx_power_dbm']);
        $this->assertSame(1235, $result['onts'][0]['distance_m']);
        $this->assertSame('22-10-2026 09:39:28', $result['onts'][0]['last_down_time']);
        $this->assertSame('dying-gasp', $result['onts'][0]['last_down_cause']);
        $this->assertSame('offline', $result['onts'][1]['run_state']);
        $this->assertArrayNotHasKey('ont_rx_power_dbm', $result['onts'][1]);
        $this->assertArrayNotHasKey('ont_tx_power_dbm', $result['onts'][1]);
        $this->assertSame([[0, 1, 0]], $result['scanned_ports']);
    }

    public function test_status_scan_checkpoints_empty_ports_for_inventory_storage(): void
    {
        $session = new class implements CliSession
        {
            public function open(): void {}

            public function run(string $command, ?int $timeout = null): string
            {
                return 'Failure: No ONT found on this port.';
            }

            public function close(): void {}
        };
        $checkpoints = [];

        $result = (new HuaweiMa5800Scraper(new HuaweiParser))->scrapeAll($session, [
            'ports' => ['0/1/1'],
            'detail' => false,
            'model' => false,
            'checkpoint' => function (array $onts, string $position) use (&$checkpoints): void {
                $checkpoints[] = [$onts, $position];
            },
        ]);

        $this->assertSame([[[], '0/1/1']], $checkpoints);
        $this->assertSame([[0, 1, 1]], $result['scanned_ports']);
    }

    public function test_summary_parser_resolves_vendor_from_serial_oui_without_model_phase(): void
    {
        $parser = new HuaweiParser;

        $rows = $parser->parseOntSummary(
            "0 online 22-10-2026 10:28:46 22-10-2026 09:39:28 dying-gasp\n"
            ."0 485754430A1B2C3D EG8141H5 1235 -25.53/2.28 CUSTOMER-ONE\n"
            ."1 online 22-10-2026 10:28:46 22-10-2026 09:39:28 -\n"
            ."1 434454430A1B2C3E FD511GD 1235 -25.53/2.28 CUSTOMER-TWO\n"
            ."2 online 22-10-2026 10:28:46 22-10-2026 09:39:28 -\n"
            ."2 54504C47A1B2C3E XC220-G3 1235 -25.53/2.28 CUSTOMER-THREE\n"
        );

        $this->assertSame(['HWTC', 'CDTC', 'TPLG'], array_column($rows, 'ont_vendor'));
    }

    public function test_summary_parser_collects_rx_tx_optical_power(): void
    {
        $rows = (new HuaweiParser)->parseOntSummary(
            "0 online 22-10-2026 10:28:46 22-10-2026 09:39:28 dying-gasp\n"
            ."0 485754430A1B2C3D EG8141H5 1235 -25.53/2.28 CUSTOMER-ONE\n"
        );

        $this->assertCount(1, $rows);
        $this->assertSame('online', $rows[0]['run_state']);
        $this->assertSame('485754430A1B2C3D', $rows[0]['serial_number']);
        $this->assertSame(-25.53, $rows[0]['ont_rx_power_dbm']);
        $this->assertSame(2.28, $rows[0]['ont_tx_power_dbm']);
    }

    public function test_summary_does_not_emit_null_identity_fields_for_dash_values(): void
    {
        $rows = (new HuaweiParser)->parseOntSummary(
            "0 offline - - -\n"
            ."0 - - - -/- -\n"
        );

        $this->assertCount(1, $rows);
        $this->assertArrayNotHasKey('serial_number', $rows[0]);
        $this->assertArrayNotHasKey('ont_model', $rows[0]);
        $this->assertArrayNotHasKey('distance_m', $rows[0]);
    }

    public function test_it_parses_wan_ipv4_address_and_ignores_unassigned_address(): void
    {
        $parser = new HuaweiParser;

        $this->assertSame(
            ['wan_ip_address' => '192.0.2.10'],
            $parser->parseWanInfo("Connection type : Route\nIPv4 address : 192.0.2.10\n")
        );
        $this->assertSame(
            ['wan_ip_address' => null],
            $parser->parseWanInfo("IPv4 address : 0.0.0.0\n")
        );
        $this->assertSame([], $parser->parseWanInfo("Connection type : Route\n"));
    }

    public function test_it_rejects_non_whitelisted_cli_commands_before_connecting(): void
    {
        $session = new SshCliSession('127.0.0.1', 22, 'user', 'password');

        $this->expectException(CommandRejectedException::class);
        $session->run('system-view');
    }

    public function test_cli_factory_uses_the_application_ssh_configuration(): void
    {
        $olt = new Olt;
        $olt->setRawAttributes([
            'name' => 'OLT test',
            'host' => '127.0.0.1',
            'ssh_enabled' => true,
            'ssh_port' => 2222,
            'ssh_username' => 'netops',
            'ssh_password' => 'secret',
            'transport_type' => 'tcp',
        ]);

        $this->assertInstanceOf(SshCliSession::class, (new CliSessionFactory)->make($olt));
    }

    public function test_cli_factory_rejects_olts_without_ssh_enabled(): void
    {
        $olt = new Olt;
        $olt->setRawAttributes([
            'name' => 'OLT test',
            'ssh_enabled' => false,
            'transport_type' => 'tcp',
        ]);

        $this->expectException(OltConnectionException::class);
        (new CliSessionFactory)->make($olt);
    }
}

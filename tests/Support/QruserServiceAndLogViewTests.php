<?php

namespace Tests\Support;

use App\Services\Theme\BladeRenderer;
use App\Services\Theme\ThemeSelection;
use DOMXPath;
use Illuminate\Http\Request;
use Illuminate\Support\HtmlString;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

trait QruserServiceAndLogViewTests
{
    public function test_all_service_entries_render_their_list_contract(): void
    {
        $this->seedTemplateLookups();
        $pages = ['service', 'service_cdn', 'service_cloud', 'service_cloud_server', 'service_domain',
            'service_hosting', 'service_product', 'service_server', 'service_sms', 'service_soft', 'service_ssl'];
        $this->assertSame(array_combine($pages, array_map(static fn ($page) => $page.'.blade.php', $pages)),
            ThemeSelection::serviceTemplates('QRuser'));

        $hostileText = 'Desk & Rack "</script><em data-fixture-marker>plain text</em>';
        $scriptPath = 'themes/clientarea/QRuser/assets/js/service-list.js';
        $this->assertFileExists(public_path($scriptPath));
        $scriptUrl = '/'.$scriptPath.'?v='.substr(hash_file('sha256', public_path($scriptPath)), 0, 12);
        foreach ($pages as $page) {
            $ssl = $page === 'service_ssl';
            $query = ['groupid' => 4, 'keywords' => $hostileText, 'sort' => 'desc',
                'orderby' => 'nextduedate', 'page' => 2, 'limit' => 15];
            // Cover omitted, scalar and nested status inputs as well as the usual array.
            $query += match ($page) {
                'service' => [],
                'service_cloud' => ['domain_status' => 'Active'],
                default => ['domain_status' => ['Active', ['invalid']]],
            };
            $this->bindRequest($page, $query);
            $data = array_replace($this->qruserData(), [
                'TplName' => $page, 'isSslPage' => $ssl, 'Total' => 1, 'Limit' => 15,
                'Service' => [
                    'domainstatus' => $ssl ? ['Active' => ['name' => 'Certificate active']] : ['Active' => 'Active'],
                    'list' => [[
                        'id' => 22, 'domainstatus' => 'Active', 'productname' => 'Application & Hosting',
                        'domain' => 'host.example.test', 'dedicatedip' => '192.0.2.1',
                        'assignedips' => ['192.0.2.1', '192.0.2.2'], 'billingcycle' => 'monthly',
                        'domainNames_arr' => ['host.example.test'], 'used_domainNames' => 1,
                        'certssl_cert_type' => 'DV', 'notes' => $hostileText,
                    ]],
                ],
            ]);
            $html = app(BladeRenderer::class)->renderBlade('themes.clientarea.QRuser.'.$page, $data, config: ['autoinclude' => true]);
            $xpath = $this->htmlXPath($html);
            $this->assertCount(1, $xpath->query('//meta[@name="csrf-token"]'), $page);
            $this->assertCount(1, $xpath->query('//script[@src="/browser-csrf.js"]'), $page);
            foreach ([
                '//select[@id="statusSel" and @multiple]/option[@value="Active"]',
                '//input[@id="searchInp"]', '//*[@id="searchIcon"]',
                '//table/thead//th[@prop="domainstatus"]', '//table/thead//th[@prop="nextduedate"]',
                '//input[@id="customCheck" and @name="headCheckbox"]',
                '//tbody[@id="serviceTbody"]//input[@id="customCheck22" and @data-status="Active"]',
                '//tbody[@id="serviceTbody"]//a[contains(@href, "servicedetail?id=22") and @class="text-dark"]',
                '//select[@id="limitSel"]/option[@value="15" and @selected]',
                '//form[@id="modifyNotesForm"]//input[@id="notesInp"]',
                '//button[@id="modifyNotesSubmit"]',
                '//*[@id="service22" and @onclick="getSingleStatus(this.dataset.hostId)"]',
            ] as $selector) {
                $this->assertCount(1, $xpath->query($selector), $page.' '.$selector);
            }
            $this->assertCount(0, $xpath->query('//*[@data-fixture-marker]'));
            $this->assertSame($hostileText, $xpath->query('//*[@data-note]/@data-note')->item(0)?->nodeValue);
            $scripts = $xpath->query('//script[@src="'.$scriptUrl.'"]');
            $this->assertCount(1, $scripts);
            $this->assertCount(1, $xpath->query('//script[@data-service-list]/preceding-sibling::script[1][contains(@src, "/clipboard.min.js")]'));
            $this->assertCount(0, $xpath->query('//script[contains(@src, "clipboard.min.js}")]'));
            $config = json_decode($scripts->item(0)->getAttribute('data-service-list'), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame(array_map('strval', array_intersect_key($query, $config['query'])), $config['query']);
            $this->assertSame(is_array($query['domain_status'] ?? null) ? ['Active'] : [], $config['statuses']);
            $this->assertSame([22], $config['hostIds']);
            $this->assertSame($ssl ? ['Pending', 'Active', 'Verifiy_Active', 'Overdue_Active', 'Issue_Active', 'Cancelled', 'Deleted']
                : ['Pending', 'Active', 'Suspended'], $config['defaultStatuses']);

            if ($ssl) {
                $this->assertCount(1, $xpath->query('//th[normalize-space(.)="域名"]'));
                $this->assertCount(1, $xpath->query('//select[@id="statusSel"]/option[@value="Active" and @selected]'));
                $this->assertCount(1, $xpath->query('//*[@id="sslIssue"]'));
                $this->assertCount(1, $xpath->query('//a[contains(@class, "issueCertBtn") and @data-hostid="22"]'));
                $this->assertStringContainsString('host.example.test', $xpath->query('//tbody[@id="serviceTbody"]//*[@data-content]/@data-content')->item(0)->nodeValue);
                $this->assertCount(1, $xpath->query('//script[contains(@src, "/billing.js")]'));
                $this->assertCount(0, $xpath->query('//*[@id="bulkOperation"]'));
            } else {
                $this->assertCount(1, $xpath->query('//button[@id="readBtn" and @disabled]'));
                $this->assertCount(1, $xpath->query('//button[@id="bulkOperation" and @disabled]'));
                $this->assertCount(5, $xpath->query('//a[starts-with(@onclick, "handleOperating(")]'));
                $this->assertCount(1, $xpath->query('//*[@id="ips22" and @data-service-ips]'));
            }
            $data['Service']['list'] = [];
            $empty = $this->htmlXPath(app(BladeRenderer::class)->renderBlade('themes.clientarea.QRuser.'.$page, $data));
            $this->assertCount(1, $empty->query('//*[@id="serviceTbody"]//div[contains(concat(" ", normalize-space(@class), " "), " no-data ")]'));
            $this->assertCount($page === 'service' ? 1 : 0, $empty->query('//*[@id="serviceTbody"]//div[@class="empty"]/img'));
        }
    }

    public function test_service_list_keeps_os_icon_paths(): void
    {
        $this->seedTemplateLookups();
        $data = array_replace($this->qruserData(), [
            'TplName' => 'service', 'Total' => 3, 'Limit' => 15,
            'Service' => ['list' => [
                ['id' => 21, 'os_url' => 'WiNdOwS'],
                ['id' => 22, 'os_url' => 'Rocky'],
                ['id' => 23, 'os_url' => 'Windows', 'svg' => 9],
            ]],
        ]);

        $html = app(BladeRenderer::class)->renderBlade('themes.clientarea.QRuser.service', $data);
        $images = $this->htmlXPath($html)->query('//*[@id="serviceTbody"]//img[starts-with(@src, "/upload/common/system/")]/@src');
        $this->assertSame([
            '/upload/common/system/1.svg', '/upload/common/system/.svg', '/upload/common/system/9.svg',
        ], array_map(static fn ($image) => $image->nodeValue, iterator_to_array($images)));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_service_detail_panels_keep_controls_fields_assets_and_context(): void
    {
        $this->seedTemplateLookups();
        $renderer = app(BladeRenderer::class);
        $marker = 'Rack & "</script><em data-detail-marker>plain text</em>';
        $this->bindRequest('servicedetail', ['id' => '71']);
        $types = [
            'other' => ['general-controls', ['profile1', 'finance', 'settings1']],
            'hostingaccount' => ['general-controls', ['profile1', 'finance', 'settings1']],
            'cdn' => ['general-controls', ['profile1', 'finance', 'settings1']],
            'cloud' => ['cloud-charts', ['home1', 'powerBox', 'profile1', 'finance', 'settings1']],
            'dcimcloud' => ['zjmfcloud-charts', ['home1', 'powerBox', 'profile1', 'finance', 'moduleDcimCloudRescue']],
            'server' => ['dcim-charts', ['home1', 'powerBox', 'finance', 'dcimModuleReinstall', 'dcimModuleRescue']],
            'dcim' => ['dcim-charts', ['home1', 'powerBox', 'finance', 'dcimModuleReinstallDisk', 'dcimModuleRescue']],
            'ssl' => ['certificate-order', ['IssueBtn', 'sslVerification', 'sslIssue', 'sslIPdialog', 'sslOrderRemark']],
            'software' => ['software', ['validDomain', 'logTableData', 'transactionTableData', 'resetBtn']],
        ];

        foreach ($types as $type => [$panelScript, $ids]) {
            $data = array_replace($this->qruserData(), [
                'TplName' => 'servicedetail', 'ForceContract' => [], 'Ver' => 'fixture',
                'Request' => ['domain' => '', 'rootUrl' => ''],
                'Detail' => [
                    'host_data' => [
                        'id' => 71, 'type' => $type, 'productname' => 'Panel fixture', 'domainstatus' => 'Active',
                        'billingcycle' => 'monthly', 'status' => 'Paid', 'initiative_renew' => 1, 'regdate' => 1,
                        'nextduedate' => 1, 'allow_upgrade_config' => 1, 'assignedips' => [$marker, '192.0.2.10'], 'username' => $marker,
                        'password' => 'Fixture-password', 'remark' => $marker, 'dcimid' => 14,
                        'password_rule' => ['rule' => ['num' => 1, 'upper' => 1, 'lower' => 1, 'special' => 0]],
                        'certssl_orderinfo' => ['domainNames' => $marker, 'domainNames_arr' => [$marker], 'used_domainNames' => $marker],
                    ],
                    'module_power_status' => 1, 'module_chart' => [['type' => 'traffic', 'title' => 'Fixture chart']],
                    'dcim' => ['auth' => ['traffic' => 'on']],
                    'module_button' => [
                        'console' => [['func' => 'vnc', 'type' => 'console', 'name' => 'VNC']],
                        'control' => [['func' => 'crack_pass', 'type' => 'default', 'name' => 'Reset password']],
                    ],
                    'local_security_groups' => $type === 'dcimcloud',
                    'module_client_area' => [['key' => 'fixture-tab', 'name' => 'Module tab']],
                    'module_client_main_area' => [['name' => 'Fixture domain', 'value' => $marker]],
                    'config_options' => [['name' => 'Spec', 'sub_name' => 'Fixture value']],
                    'cloud_os_group' => [['id' => 1, 'name' => 'Linux']],
                    'cloud_os' => [['id' => 2, 'group' => 1, 'name' => $marker]],
                ],
                'Renew' => ['host' => ['billingcycle' => 'monthly', 'status' => 'Paid']],
                'Cancel' => ['cancelist' => [], 'host_cancel' => []],
            ]);
            $data['Lang']['copy_succeeded'] = $marker;
            $html = $renderer->renderBlade('themes.clientarea.QRuser.servicedetail', $data, config: ['autoinclude' => true]);
            $xpath = $this->htmlXPath($html);
            $expectedSecurityPanel = $type === 'dcimcloud' ? 1 : 0;
            $this->assertCount($expectedSecurityPanel, $xpath->query('//a[@href="#local-security-groups"]'));
            $this->assertCount($expectedSecurityPanel, $xpath->query('//*[@id="local-security-groups"]//form[@data-sg="editor"]'));
            $this->assertCount($expectedSecurityPanel, $xpath->query('//script[contains(@src,"service-detail-security-groups.js?v=")]'));
            foreach ($ids as $id) {
                $this->assertCount(1, $xpath->query('//*[@id="'.$id.'"]'), $type.' #'.$id);
            }
            foreach ([
                '//meta[@name="csrf-token"]',
                '//*[@id="renewDiv"]',
                '//script[contains(@src, "/qruser-renew-promo.js?v=")]',
                '//*[@id="modifyRemarkModal"]//input[@id="remarkInp"]',
                '//form[@id="resetPassword"]//input[@name="password"]',
                '//*[@id="moduleReinstall"]//input[@name="func" and @value="reinstall"]',
                '//*[@id="moduleReinstall"]//select[@name="os"]',
            ] as $selector) {
                $this->assertCount(1, $xpath->query($selector), $type.' '.$selector);
            }
            $this->assertSame($marker, $xpath->query('//*[@id="remarkInp"]/@value')->item(0)->nodeValue);
            $this->assertCount(0, $xpath->query('//*[@data-detail-marker]'));
            $this->assertCount(0, $xpath->query('//script[contains(., "function getPowerStatus") or contains(., "function handleVerifyContent")]'));
            if ($type === 'ssl') {
                $this->assertCount(1, $xpath->query('//form[@id="issus_form"]//textarea[@name="csr_text"]'));
                $this->assertCount(1, $xpath->query('//form[@id="issus_form"]//textarea[@name="domainNames"]'));
                $this->assertCount(1, $xpath->query('//*[@id="sslVerification"]//select[@id="domainCurrent"]'));
                $this->assertCount(1, $xpath->query('//*[@id="sslOrderRemarkInput" and @required]'));
            } elseif ($type !== 'software') {
                $this->assertStringContainsString($marker, $xpath->query('//template[@id="serviceDetailLoginInformation"]')->item(0)->textContent);
            }

            $scripts = $this->detailAssetNames($xpath);
            $configIndex = array_search('service-detail-config.js', $scripts, true);
            $panelIndex = array_search('service-detail-'.$panelScript.'.js', $scripts, true);
            $shellIndex = array_search('service-detail-shell.js', $scripts, true);
            $legacyIndex = array_search('servicedetail.js', $scripts, true);
            $this->assertIsInt($configIndex);
            $this->assertIsInt($panelIndex, $type);
            $this->assertIsInt($shellIndex);
            $this->assertIsInt($legacyIndex);
            $this->assertLessThan($panelIndex, $configIndex);
            $this->assertLessThan($shellIndex, $panelIndex);
            $this->assertLessThan($legacyIndex, $shellIndex);
            $clipboardIndex = array_search('clipboard.min.js', $scripts, true);
            $this->assertIsInt($clipboardIndex);
            $this->assertLessThan($panelIndex, $clipboardIndex);
            if (in_array($type, ['cloud', 'dcimcloud', 'server', 'dcim'], true)) {
                $chartIndex = array_search('echarts.min.js', $scripts, true);
                $this->assertIsInt($chartIndex);
                $this->assertLessThan($panelIndex, $chartIndex);
                $this->assertCount(1, $xpath->query('//*[@id="powerBox"]//*[@id="powerStatusIcon" and not(@data-html)]'));
            }
            if (in_array($type, ['cloud', 'dcimcloud', 'other', 'hostingaccount', 'cdn', 'software'], true)) {
                $this->assertCount(1, $xpath->query('//*[@id="module_client_area_fixture-tab"]/*[@data-service-detail-module="fixture-tab"]'));
                $this->assertCount(1, $xpath->query('//script[contains(@src, "/service-detail-module-tabs.js?v=")]'));
            }
            if ($type === 'ssl') {
                $billingIndex = array_search('billing.js', $scripts, true);
                $this->assertIsInt($billingIndex);
                $this->assertLessThan($panelIndex, $billingIndex);
                $this->assertLessThan(array_search('service-detail-certificate-fields.js', $scripts, true),
                    array_search('service-detail-certificate-verification.js', $scripts, true));
            }

            $configs = $xpath->query('//script[@data-service-detail]');
            $this->assertCount(1, $configs);
            $config = json_decode($configs->item(0)->getAttribute('data-service-detail'), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame('71', $config['id']);
            $this->assertSame('71', $config['hostId']);
            $this->assertSame($marker, $config['labels']['copy_succeeded']);
            $this->assertSame([$marker, '192.0.2.10'], $config['assignedIps']);
            $this->assertSame(1, $config['passwordRules']['num']);
            $this->assertArrayNotHasKey('password', $config);
        }
    }

    public function test_refactored_detail_table_fragments_keep_fields_pagination_and_label_sources(): void
    {
        $this->bindRequest('servicedetail', ['id' => '71', 'page' => '3']);
        $data = $this->qruserData() + [
            'Limit' => 15, 'Total' => 1, 'Pages' => 'Pages fixture',
            'item' => ['each_page' => 'General billing label'],
            'HostRecharge' => [['pay_time' => 1, 'trans_id' => 'Txn & reference', 'gateway' => 'Fixture gateway']],
            'RecordLog' => [['create_time' => 1, 'description' => '<em>Raw detail</em>', 'user' => 'Fixture operator']],
        ];
        foreach (['general-table-billing', 'servicedetail-billing', 'general-table-log', 'servicedetail-log'] as $page) {
            $html = app(BladeRenderer::class)->renderBlade('themes.clientarea.QRuser.servicedetail.'.$page, $data);
            $xpath = $this->htmlXPath($html);
            $billing = str_ends_with($page, 'billing');
            $this->assertCount(1, $xpath->query('//table/tbody/tr'));
            $this->assertCount($billing ? 5 : 4, $xpath->query('//table/tbody/tr/td'));
            $this->assertCount(1, $xpath->query('//select[@id="limitSel"]/option[@value="15" and @selected]'));
            $this->assertCount(1, $xpath->query('//select[contains(@onchange, "'.($billing ? 'getGeneralBilling' : 'getGeneralLog').'")]'));
            $this->assertStringContainsString($billing ? 'Txn & reference' : '<em>Raw detail</em>', $xpath->query('//tbody')->item(0)->textContent);
            $this->assertCount(0, $xpath->query('//tbody//em'));
            $this->assertStringContainsString('Pages fixture', $html);
            $this->assertSame($page === 'general-table-billing', str_contains($html, 'General billing label'));
            $this->assertSame(['service-detail-log-pagination.js'], $this->detailAssetNames($xpath));
        }
    }

    public function test_log_tables_keep_their_description_and_timestamp_markup(): void
    {
        $reference = '<a class="el-link el-link--primary is-underline" href="/servicedetail?id=11"><span>Host ID:11 &amp; detail</span></a>';
        $cases = [
            'systemlog' => ['SystemLog', ' class="d-flex"', 'Y-m-d H:i', new HtmlString($reference), $reference],
            'loginlog' => ['LoginLog', '', 'Y-m-d H:i:s', '<em>Login & detail</em>', '&lt;em&gt;Login &amp; detail&lt;/em&gt;'],
            'apilog' => ['APILog', ' class="d-flex"', 'Y-m-d H:i', '<em>API & detail</em>', $reference],
        ];
        $renderer = app(BladeRenderer::class);
        foreach ($cases as $page => [$key, $class, $format, $description, $firstDescription]) {
            $this->bindRequest($page);
            $firstRow = ['create_time' => '1760000001', 'description' => $description, 'ipaddr' => '192.0.2.4', 'user' => 'Fixture & User'];
            $secondRow = ['create_time' => '2025-10-10 12:34:56', 'description' => '&lt;em&gt;Text &amp; value&lt;/em&gt;'];
            if ($page === 'apilog') {
                $firstRow['description_parts'] = [['type' => 'reference', 'resource' => 'host', 'id' => '11', 'text' => 'Host ID:11 & detail']];
            }
            $data = $this->qruserData() + [$key => [$firstRow, $secondRow, [], ['create_time' => 'invalid']]];
            $html = $renderer->renderBlade('themes.clientarea.QRuser.'.$page, $data, config: ['autoinclude' => false]);
            $xpath = $this->htmlXPath($html);

            $secondDescription = $page === 'apilog' ? '&lt;em&gt;Text &amp; value&lt;/em&gt;' : '&amp;lt;em&amp;gt;Text &amp;amp; value&amp;lt;/em&amp;gt;';
            if ($page === 'apilog') {
                $firstDescription .= "\n    ";
                $secondDescription .= "\n";
            }
            $timestamps = [1760000001, strtotime('2025-10-10 12:34:56'), 0, 0];
            $descriptions = [$firstDescription, $secondDescription, '', ''];
            $body = "<tbody>\n";
            foreach ($descriptions as $index => $expectedDescription) {
                $time = date($format, $timestamps[$index]);
                $ip = $index === 0 ? '192.0.2.4' : '';
                $user = $index === 0 ? 'Fixture &amp; User' : '';
                $body .= "<tr>\n<td$class>$expectedDescription</td>\n<td>$time</td>\n<td>$ip</td>\n<td>$user</td>\n</tr>\n";
            }
            $this->assertStringContainsString($body.'</tbody>', $html, $page);
            $this->assertCount(1, $xpath->query('//thead//th[@prop="create_time"]'), $page);
            $this->assertCount($page === 'loginlog' ? 0 : 1, $xpath->query('//colgroup/col[@width="50%"]'), $page);
            $this->assertCount($page === 'loginlog' ? 0 : 1, $xpath->query('//tbody//a[@href="/servicedetail?id=11"]'), $page);
            $this->assertCount(0, $xpath->query('//tbody//em'), $page);

            $emptyHtml = $renderer->renderBlade('themes.clientarea.QRuser.'.$page, $this->qruserData(), config: ['autoinclude' => false]);
            $this->assertStringContainsString("<tbody>\n</tbody>", $emptyHtml, $page);
        }
    }

    private function detailAssetNames(DOMXPath $xpath): array
    {
        $names = [];
        foreach ($xpath->query('//script[@src]/@src') as $source) {
            $path = parse_url($source->nodeValue, PHP_URL_PATH);
            $name = basename($path);
            $names[] = $name;
            if (!str_starts_with($name, 'service-detail-')) {
                continue;
            }
            $file = public_path(ltrim($path, '/'));
            $this->assertFileExists($file);
            $this->assertSame('v='.substr(hash_file('sha256', $file), 0, 12), parse_url($source->nodeValue, PHP_URL_QUERY));
        }

        return $names;
    }
}

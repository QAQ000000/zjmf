#!/usr/bin/env bash
# Small, explicit CI suites. Keep database-sensitive fixtures on their intended drivers.
set -euo pipefail
cd "$(dirname "$0")/.."
source scripts/php-cli.sh
export APP_ENV=testing APP_DEBUG=false CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync MAIL_MAILER=array
export APP_KEY="base64:$("$APP_PHP" -r 'echo base64_encode(random_bytes(32));')"
export DB_URL='' DB_PREFIX=''
shared=(RenewalPromotion ServerCredentialMigration AdminServerCredentialPersistence NotificationHostCredential HostPasswordWrite
    OpenApiGateway CatalogueCurrencyAndGateway ClientOptionalRequestDefaults ContactRoutePermissions HomeContactPermissions
    OpenApiCartAndMessagePermissions GatewayCallbackRouting AdminEmptyPluginLists AddonRetirementNavigation SecurityHardening
    ClientStatusDisplay TicketAttachmentWorkflow ResourceOperationAuthorization UploadValidationBoundary
    HomeHostDetailReadProjection AdminListQueryBudget ClientSecurityGroups)
case ${1:-} in
    sqlite)
        export ZJMF_TEST_MYSQL=0 DB_CONNECTION=sqlite DB_DATABASE=:memory:
        suite=(AppFileSize VncPageCompatibility VncLaunchTokenPropagation DcimVncHostPasswordToken DcimClientReadRoutes
            DcimCloudPanelResponse UpstreamProductListCompatibility CartCredentials HostNotes UpstreamProvisioningState ManualResourceSaveCompatibility
            OpenApiHostModuleProjection HostUpstreamDispatch AdminHostDetailProjection AdminTicketHostMissingDefaults AdminBusinessMissingDefaults
            SecurityHeaders LegacyAdminQuerySource LegacyDebugOutput
            UpstreamHostHeaderCompatibility HomeHostHeaderRegression OpenApiDocumentSignatureCompatibility
            ClientHostDetailsWorkflow InvoiceBalanceWorkflow AutomaticRenewal RenewalSuspension BalanceRenewalFulfillment PaidRenewalRecovery "${shared[@]}")
        runner=("$APP_PHP" -d disable_functions= -d opcache.enable_cli=0 -d memory_limit=1G vendor/bin/phpunit --do-not-cache-result)
        ;;
    mysql)
        suite=(FreshMysqlInstallation RenewalPromotionMysqlConcurrency RenewalBalancePaymentMysqlConcurrency CheckoutCartMysqlConcurrency
            UpstreamExpiryMonitor AutomaticRenewal BalanceRenewalFulfillment CronHostExpiry CheckoutHostCreationRecovery ZjmfHostCreateWorkflow
            CheckoutChannelCompatibility PaidInvoiceEffectRefund CartCheckoutOsCompatibility PluginBladeTheme QruserBladeParity
            TemplatePaymentWorkflow AdminManualInvoiceWorkflow AdminOrderDeliveryMysql CheckoutRetryRedirect CertificationSubmissionWorkflow
            AdminProductUpstreamEdit CustomOptionMargins AdminOrderOptionalOsCompatibility BusinessDatabaseUpgrade CronCandidateSnapshot
            DcimAddOnMysqlConcurrency DcimAddOnOrder HomeAcceptanceDefaultsRegression HomeCartUpstreamContract
            RegistrationEmailAllowlistSettings RemovedDriverUpgradePath RenewalAndCreditRepaymentAccounting
            RoundNineRenewalDefaults AdminViewDisplay CreditStatementQueryBudget AdminSaveMissingFieldCompatibility
            OpenApiProductCatalogDefaults EmailLegacyTemplateRendering HpjGatewayReceipt InvoicePartialRefundDisplay "${shared[@]}")
        runner=(bash scripts/test-mysql57.sh)
        ;;
    *) echo 'Usage: bash scripts/test-regression.sh sqlite|mysql' >&2; exit 2 ;;
esac
if [[ $# != 1 ]]; then echo 'Expected only one database driver.' >&2; exit 2; fi
files=()
for name in "${suite[@]}"; do files+=("tests/Feature/${name}Test.php"); done
exec "${runner[@]}" --fail-on-empty-test-suite --fail-on-skipped "${files[@]}"

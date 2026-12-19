<?php
//Test
require_once __DIR__ . "/../conf/config.php";
require_once dirname(__DIR__, 3) . '/app/WorkspaceSecurity.php';
require_once __DIR__ . "/../lib/database/DatabaseServer.php";
require_once __DIR__ . "/../lib/database/apiUtil.php";
require_once __DIR__ . "/../lib/date/i_date.class.php"; //pageStatus.class
require_once __DIR__ . "/class/pageStatus.class.php"; //pageStatus.class
if (!isset($_SESSION['user_id'])) {
    echo "<script>window.top.location.href =\"../access/signin.php\"</script>";
    exit;
}
$adminDetailCheckId = intval($_GET['admin_detail_check_id'] ?? 0);
$adminDetailTab = intval($_GET['admin_detail_tab'] ?? 0);
if (isset($_GET['admin_detail_check_id']) &&
    (intval($_SESSION['dc_center_user'] ?? 0) !== 1 || $adminDetailCheckId <= 0 || $adminDetailTab < 0 || $adminDetailTab > 2)) {
    http_response_code(403);
    exit('ไม่มีสิทธิ์เปิดแท็บแก้ไข ADMIN หรือรายการไม่ถูกต้อง');
}
$db = new DatabaseServer();
if ($adminDetailCheckId > 0) {
    $js = 'checking.js?__dc=' . filemtime(__DIR__ . '/tor/checking.js');
} else {
    $pg = new clsPageStatus($db, $_GET["st"] ?? $_SESSION["st"] ?? null);
    $_SESSION["st"] = $_GET["st"] ?? $_SESSION["st"] ?? null;
    $scriptFile = __DIR__ . '/tor/' . $pg->get_js() . '.js';
    $js = $pg->get_js() . ".js?__dc=" . (is_file($scriptFile) ? filemtime($scriptFile) : __VPRODUCT_);
}
?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">

    <head>
        <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
        <base href="/supplies/sp/" />
        <title><?php echo COMPANY_NAME; ?></title>
        <!-- System ERP :: Src js  -->
        <?php include __DIR__ . "/../lib/loadJs.php"; ?>
<?php include __DIR__ . "/../lib/loadCss.php"; ?>
        <style type="text/css">
            .checking-disbursement-options {
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                gap: 4px 8px;
                padding-bottom: 4px;
            }
            .checking-disbursement-options > * {
                flex: 0 0 auto;
                max-width: 100%;
            }
            .checking-disbursement-options .x-form-check-wrap {
                white-space: nowrap;
            }

            .checking-enable-button {
                background: #15803d !important;
                border: 1px solid #166534 !important;
                border-radius: 6px;
                padding: 3px 10px;
                margin-left: 6px !important;
                box-shadow: 0 2px 3px rgba(0,0,0,.18);
            }
            .checking-enable-button .x-btn-tl,
            .checking-enable-button .x-btn-tr,
            .checking-enable-button .x-btn-tc,
            .checking-enable-button .x-btn-ml,
            .checking-enable-button .x-btn-mr,
            .checking-enable-button .x-btn-mc,
            .checking-enable-button .x-btn-bl,
            .checking-enable-button .x-btn-br,
            .checking-enable-button .x-btn-bc { background: transparent !important; }
            .checking-enable-button .x-btn-text {
                color: #fff !important;
                font-size: 14px !important;
                font-weight: bold !important;
                min-height: 24px;
                padding-left: 25px !important;
                background-size: 20px 20px;
            }
            .checking-enable-button.x-btn-over { background: #166534 !important; }
            .checking-enable-button.x-btn-focus { outline: 3px solid #86efac; outline-offset: 2px; }
            .checking-enable-button.x-item-disabled { opacity: .55; box-shadow: none; }
        </style>
        <!-- System ERP :: -->
        <script type="text/javascript" src="../lib/right/GrantPermission.php?_dc=<?= __VPRODUCT_; ?>&f=<?php echo $_SERVER["PHP_SELF"]; ?>"></script>
        <!-- System ERP :: -->
        <script type="text/javascript" src="./js/helps/checkingHelp.js?_dc=<?= __VPRODUCT_; ?>"></script>
        <script type="text/javascript">
            /*
             * IIS canonicalizes *.php to an extensionless URL with HTTP 301.
             * Browsers may turn a POST into GET while following that redirect,
             * which drops the request body. Normalize the affected ExtJS API
             * URLs before the request is sent so mode/type remain intact.
             */
            (function installIisPostUrlNormalizer() {
                if (!Ext.data || !Ext.data.Connection || Ext.iisPostUrlNormalizerInstalled) {
                    return;
                }

                var originalRequest = Ext.data.Connection.prototype.request;
                var affectedEndpoints = /(mnCheckingController|All_PoWorkingImpHdr)\.php(?=([?#]|$))/i;

                Ext.data.Connection.prototype.request = function (options) {
                    if (options && typeof options.url === "string") {
                        options.url = options.url.replace(affectedEndpoints, "$1");
                    }

                    return originalRequest.call(this, options);
                };

                Ext.iisPostUrlNormalizerInstalled = true;
            }());

            //--------config ---------------------------------------------------------------
            <?php if ($adminDetailCheckId > 0): ?>
            Ext.menu_name = 'รายละเอียด ADMIN';
            Ext.menu_code = '';
            Ext.menu_id = 0;
            Ext.menu_type_id = 0;
            Ext.menu_i_alarm = 0;
            Ext.menu_i_day = 0;
            Ext.menu_i_config = 0;
            Ext.menu_js = 'checking';
            Ext.adminDetailEditor = <?= json_encode(array('checkId'=>$adminDetailCheckId,'tab'=>$adminDetailTab)) ?>;
            <?php else: ?>
            Ext.menu_name = '<?PHP echo "{$pg->get_menu()}";
$_SESSION['menu'] = "{$pg->get_menu()}"; ?>';
            Ext.menu_code = '<?PHP echo "{$pg->get_code()}"; ?>';
            Ext.menu_id = <?PHP echo "{$pg->get_id()}"; ?>;
            Ext.menu_type_id = <?PHP echo "{$pg->get_type_id()}"; ?>;
            Ext.menu_i_alarm = <?PHP echo "{$pg->get_i_alarm()}"; ?>;
            Ext.menu_i_day = <?PHP echo "{$pg->get_i_day()}"; ?>;
            Ext.menu_i_config = <?PHP echo "{$pg->get_i_config()}"; ?>;
            Ext.menu_js = '<?PHP echo "{$pg->get_js()}"; ?>';
            <?php endif; ?>
            Ext.checkingAdminCsrf = <?= json_encode(WorkspaceSecurity::csrfToken()) ?>;

            console.log(
                    '\n\r f_under_rate =>' + Ext.f_under_rate
                    + '\n\r menu_code =>' + Ext.menu_code
                    + '\n\r menu_name =>' + Ext.menu_name
                    );

            //------------------------------------------------------------------------------
        </script>

        <script type="text/javascript" src="./uiData/configStoreUi.js?_dc=<?= __VPRODUCT_; ?>"></script>
        <script type="text/javascript" src="../js/config_function.js?dc=<?= __VPRODUCT_ ?>"></script>
        <script type="text/javascript" src="./tor/receive-validation/ui/receive-validation-history.js?_dc=<?= __VPRODUCT_; ?>"></script>
        <script type="text/javascript" src="./tor/checkingAdmin.js?_dc=<?= filemtime(__DIR__ . '/tor/checkingAdmin.js'); ?>"></script>
        <script type="text/javascript" src="./tor/contractDetails.js?_dc=<?= filemtime(__DIR__ . '/tor/contractDetails.js'); ?>"></script>
        <script type="text/javascript" src="./tor/checkingParent.js?_dc=<?= filemtime(__DIR__ . '/tor/checkingParent.js'); ?>"></script>
        <script type="text/javascript" src="./tor/checkingChildNumber.js?_dc=<?= filemtime(__DIR__ . '/tor/checkingChildNumber.js'); ?>"></script>
        <script type="text/javascript" src="./tor/checkingClosedPeriod.js?_dc=<?= filemtime(__DIR__ . '/tor/checkingClosedPeriod.js'); ?>"></script>
        <script type="text/javascript" src="./tor/<?PHP echo $js; ?>"></script>
        <?php if ($adminDetailCheckId > 0): ?>
        <style>#tabpanel-edit-custom > .x-tab-panel-header{display:none!important}</style>
        <?php endif; ?>
        <!-- <script type="text/javascript" src="./tor/deliverWork.js?_dc=<?= __VPRODUCT_; ?>"></script> -->
        <!-- <script type="text/javascript" src="./tor/pageStatus.js?_dc=<?= __VPRODUCT_; ?>"></script> -->
          <!--<script type="text/javascript" src="./tor/receive-validation/ui/console-log-window.js?_dc=<?= __VPRODUCT_; ?>"></script>-->

        <style type="text/css">
            #i_status_checkingID input[type="radio"]:checked+label {
                font-weight: bold;
                border-bottom: 1px solid #000;
                text-decoration: underline;
            }

            .ext-el-mask {
                background-color: #ffff;
                opacity : 0;
            }
            .disabled-row {

                color: #15428b !important;
                text-decoration: line-through;
                font-style: italic !important;

            }

            .warning-label-style {
                font-weight: bold !important;
                color: red;
            }

            label[for=is_stockID],
            label[for=i_is_advanceID],
            label[for=i_is_advanceID],
            label[for=i_is_productID] {
                font-weight: bold !important;
            }

            .x-form-display-field {
                padding: 2px;
            }

            .topAlign {
                color: blue !important;
                border-bottom: 1px solid #ccc;
            }

            input.fqty {
                width: 80%;
            }

            .bnt-null {
                padding: 2px;
            }

            .td-succeed {
                background: #e4ffe4;
            }

            .loader {
                border: 4px solid #B9B9B9;
                border-radius: 50%;
                border-top: 4px solid #3498db;
                width: 12px;
                height: 12px;
                -webkit-animation: spin 1s linear infinite;
                /* Safari */
                animation: spin 1s linear infinite;
            }

            .color-green {
                background: #E4FFE4;
            }

            .color-red {
                background: #FFEBEB;
            }

            .color-grey {
                background: #E6E6E6;
            }

            .color-yellow {
                background: #FEF8C2;
            }

            .td-primary {
                background: #FEFAD1;
            }

            .td-quick {
                background: #FFC9C9;
            }

            .td-mark_delete {
                background: #FEF8C2;
            }

            .delete-color-red {
                background: #ff8282;
            }

            label[for^="bbf"] {
                font-weight: bold;
                text-align: right;
            }

            /* Chrome, Safari, Edge, Opera */
            input::-webkit-outer-spin-button,
            input::-webkit-inner-spin-button {
                -webkit-appearance: none;
                margin: 0;
            }

            /* Firefox */
            input[type=number] {
                -moz-appearance: textfield;
            }
            .row-highlight .x-grid3-cell {
                background: #ffe48d !important;
                font-weight: bold;
            }
        </style>
    </head>

    <body>
    </body>

</html>

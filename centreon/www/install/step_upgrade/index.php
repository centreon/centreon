<?php
if (strlen(session_id()) < 1) {
    session_start();
}
$step = 1;
if (isset($_SESSION['step'])) {
    $step = $_SESSION['step'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?php echo _('Centreon Upgrade'); ?></title>
    <link rel="shortcut icon" href="../img/favicon.ico">
    <link rel="stylesheet" href="./wizard.css">
    <script src="../include/common/javascript/jquery/jquery.min.js"></script>
</head>
<body>
<div id="installationContent"></div>
<div class="wz-toast" id="wizard-toast" role="alert" hidden></div>
<script src="./wizard.js"></script>
<script>wizard.load('./step_upgrade/step<?php echo (int) $step; ?>.php');</script>
</body>
</html>

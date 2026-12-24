<?php
/**
 * Shared <head> stylesheet and typography includes for Classroom Bank.
 * Expects optional $assetPrefix ('' for root pages, '../' for customer/ and admin/).
 */
$cbAssetPrefix = $assetPrefix ?? '../';
?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
<link rel="stylesheet" href="<?= htmlspecialchars($cbAssetPrefix, ENT_QUOTES, 'UTF-8') ?>assets/css/app.css">

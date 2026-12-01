<?php
$designTokensPath = __DIR__ . '/../../../public/assets/css/tokens.css';
$componentsCssPath = __DIR__ . '/../../../public/assets/css/components.css';
?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/css/tokens.css?v=<?= (int) filemtime($designTokensPath) ?>">
    <link rel="stylesheet" href="/assets/css/components.css?v=<?= (int) @filemtime($componentsCssPath) ?>">

<?php
/**
 * ==========================================================================
 * includes/head.php — Spoločná <head> sekcia pre všetky stránky
 * ==========================================================================
 *
 * ÚČEL:
 *   Vkladá opakovane používané CSS a meta tagy. Eliminuje duplicitu
 *   kódu naprieč stránkami. Stačí vytvoriť premennú $pageTitle
 *   pred require tohto súboru.
 *
 * ZODPOVEDÁ ZA BOD:
 *   (10) — Responzívny dizajn, 2 neštandardné fonty (Roboto, Merriweather),
 *          použitie Bootstrap CSS frameworku.
 *
 * KONCEPT — <meta charset="UTF-8">:
 *   Nastavuje kódovanie stránky na UTF-8, čo zabezpečuje správne
 *   zobrazenie slovenskej diakritiky (č, š, ž, ť, ď, ľ, ĺ, ŕ, ä, ô, ň).
 *   Toto je kľúčová požiadavka bodu (1) — „dbajte na správne kódovanie".
 *
 * KONCEPT — viewport:
 *   <meta name="viewport" ...> hovorí mobilným prehliadačom, aby prispôsobili
 *   šírku stránky šírke zariadenia → responzívny dizajn.
 */
?>
    <!-- Kódovanie UTF-8 pre správnu diakritiku [BOD 1] -->
    <meta charset="UTF-8">
    <!-- Viewport tag pre responzívny dizajn [BOD 10] -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Dynamický titulok stránky -->
    <title><?= htmlspecialchars($pageTitle ?? 'Olympionici SR') ?></title>

    <!-- Bootstrap 5 CSS framework — responzívna mriežka a komponenty [BOD 10] -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <!-- Google Fonts — 2 neštandardné písma [BOD 10]:
         Roboto (sans-serif) pre body text, Merriweather (serif) pre nadpisy -->
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;700&family=Merriweather:wght@400;700&display=swap" rel="stylesheet">
    <!-- Vlastný CSS súbor s ďalšími štýlmi [BOD 10] -->
    <link rel="stylesheet" href="<?= APP_BASE ?>assets/style.css">

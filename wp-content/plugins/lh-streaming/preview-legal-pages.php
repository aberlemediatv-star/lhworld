<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Legal Pages Preview - LH Streaming</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { 
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: #141414; 
            color: #fff; 
            line-height: 1.6;
        }
        .container { max-width: 900px; margin: 0 auto; padding: 40px 20px; }
        h1 { font-size: 2.5rem; margin-bottom: 30px; color: #e50914; }
        h2 { font-size: 1.5rem; margin: 30px 0 15px; color: #fff; border-bottom: 1px solid #333; padding-bottom: 10px; }
        p { margin-bottom: 15px; color: #b3b3b3; }
        ul { margin: 15px 0 15px 30px; color: #b3b3b3; }
        li { margin-bottom: 8px; }
        strong { color: #fff; }
        .nav { 
            background: #000; 
            padding: 15px 20px; 
            position: sticky; 
            top: 0; 
            z-index: 100;
            border-bottom: 1px solid #333;
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }
        .nav a { 
            color: #fff; 
            text-decoration: none; 
            padding: 8px 16px;
            border-radius: 4px;
            transition: background 0.2s;
        }
        .nav a:hover, .nav a.active { background: #e50914; }
        .lang-select { 
            margin-left: auto;
            background: #333; 
            color: #fff; 
            border: none; 
            padding: 8px 15px; 
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
        }
        .logo { color: #e50914; font-weight: bold; font-size: 1.5rem; margin-right: 20px; }
    </style>
</head>
<body>
<?php
$page = $_GET['page'] ?? 'terms';
$lang = $_GET['lang'] ?? 'en';

$site_name = 'LH Streaming';
$company_name = 'IMH Group, Inc.';
$company_address = '8 The Green Ste B, Dover, DE 19901, USA';
$support_email = 'support@laurelandhardyworld.com';

// All languages
$languages = [
    'en' => ['name' => 'English', 'flag' => '🇬🇧'],
    'de' => ['name' => 'Deutsch', 'flag' => '🇩🇪'],
    'fr' => ['name' => 'Français', 'flag' => '🇫🇷'],
    'es' => ['name' => 'Español', 'flag' => '🇪🇸'],
    'it' => ['name' => 'Italiano', 'flag' => '🇮🇹'],
    'pt' => ['name' => 'Português', 'flag' => '🇵🇹'],
    'nl' => ['name' => 'Nederlands', 'flag' => '🇳🇱'],
    'pl' => ['name' => 'Polski', 'flag' => '🇵🇱'],
    'ru' => ['name' => 'Русский', 'flag' => '🇷🇺'],
    'ja' => ['name' => '日本語', 'flag' => '🇯🇵'],
    'zh' => ['name' => '中文', 'flag' => '🇨🇳'],
    'ko' => ['name' => '한국어', 'flag' => '🇰🇷'],
    'ar' => ['name' => 'العربية', 'flag' => '🇸🇦'],
    'hi' => ['name' => 'हिन्दी', 'flag' => '🇮🇳'],
    'tr' => ['name' => 'Türkçe', 'flag' => '🇹🇷'],
    'sr' => ['name' => 'Srpski', 'flag' => '🇷🇸'],
    'hr' => ['name' => 'Hrvatski', 'flag' => '🇭🇷'],
    'et' => ['name' => 'Eesti', 'flag' => '🇪🇪'],
    'lt' => ['name' => 'Lietuvių', 'flag' => '🇱🇹'],
    'lv' => ['name' => 'Latviešu', 'flag' => '🇱🇻'],
];

// Static content for preview
$pages_content = [
    'terms' => [
        'en' => ['title' => 'Terms of Service', 'content' => '<h2>1. Acceptance of Terms</h2>
<p>By accessing and using ' . $site_name . ', you agree to be bound by these Terms of Service. If you do not agree to these terms, please do not use our service.</p>

<h2>2. Description of Service</h2>
<p>' . $site_name . ' is a video streaming platform that provides access to movies, series, and other video content through subscription or individual purchase.</p>

<h2>3. User Accounts</h2>
<p>To access certain features, you must create an account. You are responsible for maintaining the confidentiality of your account credentials and for all activities under your account.</p>

<h2>4. Subscription and Payment</h2>
<p>Subscriptions are billed in advance on a monthly or annual basis. You can cancel your subscription at any time, and it will remain active until the end of the current billing period.</p>

<h2>5. Content Usage</h2>
<p>All content is licensed, not sold. You may stream content for personal, non-commercial use only. You may not download, copy, or redistribute any content.</p>

<h2>6. Prohibited Conduct</h2>
<p>You agree not to: share your account, circumvent technical protection measures, use automated systems to access the service, or violate any applicable laws.</p>

<h2>7. Intellectual Property</h2>
<p>All content and trademarks are owned by ' . $company_name . ' or its licensors. Your use grants you no ownership rights.</p>

<h2>8. Limitation of Liability</h2>
<p>We strive for high availability but cannot guarantee uninterrupted service. We are not liable for indirect, incidental, or consequential damages.</p>

<h2>9. Changes to Terms</h2>
<p>We may modify these terms at any time. Continued use after changes constitutes acceptance of the new terms.</p>

<h2>10. Contact</h2>
<p>For questions about these terms, contact us at: ' . $support_email . '</p>'],

        'de' => ['title' => 'Nutzungsbedingungen', 'content' => '<h2>1. Annahme der Bedingungen</h2>
<p>Durch den Zugriff auf und die Nutzung von ' . $site_name . ' erklären Sie sich mit diesen Nutzungsbedingungen einverstanden.</p>

<h2>2. Beschreibung des Dienstes</h2>
<p>' . $site_name . ' ist eine Video-Streaming-Plattform, die Zugang zu Filmen, Serien und anderen Videoinhalten bietet.</p>

<h2>3. Benutzerkonten</h2>
<p>Sie sind für die Geheimhaltung Ihrer Zugangsdaten und alle Aktivitäten unter Ihrem Konto verantwortlich.</p>

<h2>4. Abonnement und Zahlung</h2>
<p>Abonnements werden monatlich oder jährlich im Voraus abgerechnet. Sie können jederzeit kündigen.</p>

<h2>5. Nutzung der Inhalte</h2>
<p>Alle Inhalte werden lizenziert, nicht verkauft. Sie dürfen Inhalte nur für persönliche, nicht-kommerzielle Zwecke streamen.</p>

<h2>10. Kontakt</h2>
<p>Bei Fragen kontaktieren Sie uns unter: ' . $support_email . '</p>'],

        'sr' => ['title' => 'Uslovi korišćenja', 'content' => '<h2>1. Prihvatanje uslova</h2>
<p>Pristupanjem i korišćenjem ' . $site_name . ', slažete se sa ovim Uslovima korišćenja.</p>

<h2>2. Opis usluge</h2>
<p>' . $site_name . ' je platforma za video strimovanje koja pruža pristup filmovima, serijama i drugim video sadržajima.</p>

<h2>3. Korisnički nalozi</h2>
<p>Odgovorni ste za čuvanje poverljivosti vaših pristupnih podataka i za sve aktivnosti na vašem nalogu.</p>

<h2>4. Pretplata i plaćanje</h2>
<p>Pretplate se naplaćuju unapred na mesečnoj ili godišnjoj osnovi. Možete otkazati pretplatu u bilo kom trenutku.</p>

<h2>10. Kontakt</h2>
<p>Za pitanja kontaktirajte nas na: ' . $support_email . '</p>'],

        'hr' => ['title' => 'Uvjeti korištenja', 'content' => '<h2>1. Prihvaćanje uvjeta</h2>
<p>Pristupanjem i korištenjem ' . $site_name . ', slažete se s ovim Uvjetima korištenja.</p>

<h2>2. Opis usluge</h2>
<p>' . $site_name . ' je platforma za video streaming koja pruža pristup filmovima, serijama i drugim video sadržajima.</p>

<h2>3. Korisnički računi</h2>
<p>Odgovorni ste za čuvanje povjerljivosti vaših pristupnih podataka i za sve aktivnosti na vašem računu.</p>

<h2>10. Kontakt</h2>
<p>Za pitanja kontaktirajte nas na: ' . $support_email . '</p>'],

        'et' => ['title' => 'Kasutustingimused', 'content' => '<h2>1. Tingimuste aktsepteerimine</h2>
<p>Kasutades ' . $site_name . ', nõustute nende kasutustingimustega.</p>

<h2>2. Teenuse kirjeldus</h2>
<p>' . $site_name . ' on video voogedastusplatvorm, mis pakub juurdepääsu filmidele, sarjadele ja muule videosisule.</p>

<h2>3. Kasutajakontod</h2>
<p>Vastutate oma sisselogimisandmete konfidentsiaalsuse ja kõigi oma konto tegevuste eest.</p>

<h2>10. Kontakt</h2>
<p>Küsimuste korral võtke meiega ühendust: ' . $support_email . '</p>'],

        'lt' => ['title' => 'Naudojimo sąlygos', 'content' => '<h2>1. Sąlygų priėmimas</h2>
<p>Naudodamiesi ' . $site_name . ', sutinkate su šiomis Naudojimo sąlygomis.</p>

<h2>2. Paslaugos aprašymas</h2>
<p>' . $site_name . ' yra vaizdo transliacijos platforma, teikianti prieigą prie filmų, serialų ir kito vaizdo turinio.</p>

<h2>3. Vartotojų paskyros</h2>
<p>Esate atsakingi už savo prisijungimo duomenų konfidencialumą ir visą veiklą savo paskyroje.</p>

<h2>10. Kontaktai</h2>
<p>Dėl klausimų susisiekite su mumis: ' . $support_email . '</p>'],

        'lv' => ['title' => 'Lietošanas noteikumi', 'content' => '<h2>1. Noteikumu pieņemšana</h2>
<p>Izmantojot ' . $site_name . ', jūs piekrītat šiem Lietošanas noteikumiem.</p>

<h2>2. Pakalpojuma apraksts</h2>
<p>' . $site_name . ' ir video straumēšanas platforma, kas nodrošina piekļuvi filmām, seriāliem un citam video saturam.</p>

<h2>3. Lietotāju konti</h2>
<p>Jūs esat atbildīgs par savu pieteikšanās datu konfidencialitāti un visām darbībām savā kontā.</p>

<h2>10. Kontakti</h2>
<p>Ja jums ir jautājumi, sazinieties ar mums: ' . $support_email . '</p>'],
    ],
    
    'privacy' => [
        'en' => ['title' => 'Privacy Policy', 'content' => '<h2>1. Introduction</h2>
<p>At ' . $company_name . ', we are committed to protecting your privacy. This policy explains how we collect, use, and protect your personal information.</p>

<h2>2. Information We Collect</h2>
<p>We collect information you provide when registering, including email address, name, and payment information. We also collect usage data such as viewing history and preferences.</p>

<h2>3. How We Use Your Information</h2>
<p>We use your information to: provide and personalize our service, process payments, send service-related notifications, and improve our platform.</p>

<h2>4. Data Sharing</h2>
<p>We do not sell your personal information. We may share data with service providers who help us operate (payment processing, hosting) under strict confidentiality agreements.</p>

<h2>5. Data Security</h2>
<p>We use industry-standard security measures to protect your information, including encryption and secure servers.</p>

<h2>6. Your Rights</h2>
<p>You have the right to access, correct, or delete your personal information. Contact us to exercise these rights.</p>

<h2>7. Contact</h2>
<p>For privacy questions, contact us at: ' . $support_email . '</p>
<p>' . $company_name . '<br>' . nl2br($company_address) . '</p>'],
    ],
    
    'about' => [
        'en' => ['title' => 'About Us', 'content' => '<h2>Our Mission</h2>
<p>We believe everyone deserves access to quality entertainment content. Our mission is to provide a seamless streaming experience with content from around the world.</p>

<h2>What We Offer</h2>
<ul>
<li><strong>Unlimited Viewing</strong> - Access to thousands of movies and series</li>
<li><strong>HD Quality</strong> - Crystal clear video on all your devices</li>
<li><strong>Multiple Devices</strong> - Watch on TV, computer, tablet, or phone</li>
<li><strong>Personalized Recommendations</strong> - Content tailored to your taste</li>
</ul>

<h2>Our Team</h2>
<p>We are a passionate team of entertainment enthusiasts, technologists, and storytellers dedicated to creating the best streaming experience.</p>

<h2>Contact</h2>
<p>Have questions or feedback? We would love to hear from you.</p>
<p>' . $company_name . '<br>' . nl2br($company_address) . '</p>'],
    ],
];

// Get content
$title = $pages_content[$page][$lang]['title'] ?? $pages_content[$page]['en']['title'] ?? 'Page';
$content = $pages_content[$page][$lang]['content'] ?? $pages_content[$page]['en']['content'] ?? '<p>Content not available.</p>';
?>

<nav class="nav">
    <span class="logo">LH Streaming</span>
    <a href="?page=terms&lang=<?= $lang ?>" class="<?= $page === 'terms' ? 'active' : '' ?>">Terms</a>
    <a href="?page=privacy&lang=<?= $lang ?>" class="<?= $page === 'privacy' ? 'active' : '' ?>">Privacy</a>
    <a href="?page=about&lang=<?= $lang ?>" class="<?= $page === 'about' ? 'active' : '' ?>">About</a>
    
    <select class="lang-select" onchange="window.location.href='?page=<?= $page ?>&lang='+this.value">
        <?php foreach ($languages as $code => $info): ?>
            <option value="<?= $code ?>" <?= $lang === $code ? 'selected' : '' ?>>
                <?= $info['flag'] ?> <?= $info['name'] ?>
            </option>
        <?php endforeach; ?>
    </select>
</nav>

<div class="container">
    <h1><?= htmlspecialchars($title) ?></h1>
    <?= $content ?>
</div>

</body>
</html>

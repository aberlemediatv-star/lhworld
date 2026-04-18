<?php
/**
 * Legal Pages Seed Data
 * 
 * Contains default content for Terms, Privacy, and About pages in all supported languages.
 * This file is loaded only during initial setup to populate the database.
 * 
 * @package LH_Streaming
 * @since 1.3.0
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Get all legal pages seed data
 * 
 * @param string $site_name Site name
 * @param string $company_name Company name
 * @param string $company_address Company address
 * @param string $support_email Support email
 * @return array Array of [page_key, language, title, content]
 */
function lh_get_legal_pages_seed($site_name, $company_name, $company_address, $support_email) {
	$pages = [];
	
	// =========================================================================
	// TERMS OF SERVICE
	// =========================================================================
	
	$pages[] = ['terms', 'en', 'Terms of Service', '<h2>1. Acceptance of Terms</h2>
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
<p>For questions about these terms, contact us at: ' . $support_email . '</p>'];

	$pages[] = ['terms', 'de', 'Nutzungsbedingungen', '<h2>1. Annahme der Bedingungen</h2>
<p>Durch den Zugriff auf und die Nutzung von ' . $site_name . ' erklären Sie sich mit diesen Nutzungsbedingungen einverstanden.</p>

<h2>2. Beschreibung des Dienstes</h2>
<p>' . $site_name . ' ist eine Video-Streaming-Plattform, die Zugang zu Filmen, Serien und anderen Videoinhalten bietet.</p>

<h2>3. Benutzerkonten</h2>
<p>Sie sind für die Geheimhaltung Ihrer Zugangsdaten und alle Aktivitäten unter Ihrem Konto verantwortlich.</p>

<h2>4. Abonnement und Zahlung</h2>
<p>Abonnements werden monatlich oder jährlich im Voraus abgerechnet. Sie können jederzeit kündigen.</p>

<h2>5. Nutzung der Inhalte</h2>
<p>Alle Inhalte werden lizenziert, nicht verkauft. Nur für persönliche, nicht-kommerzielle Zwecke.</p>

<h2>6. Verbotenes Verhalten</h2>
<p>Konto-Sharing, Umgehung technischer Schutzmaßnahmen und Gesetzesverstöße sind verboten.</p>

<h2>7. Geistiges Eigentum</h2>
<p>Alle Inhalte und Marken sind Eigentum von ' . $company_name . ' oder seinen Lizenzgebern.</p>

<h2>8. Haftungsbeschränkung</h2>
<p>Wir haften nicht für indirekte oder Folgeschäden.</p>

<h2>9. Änderungen</h2>
<p>Wir können diese Bedingungen jederzeit ändern.</p>

<h2>10. Kontakt</h2>
<p>Kontakt: ' . $support_email . '</p>'];

	// =========================================================================
	// PRIVACY POLICY
	// =========================================================================
	
	$pages[] = ['privacy', 'en', 'Privacy Policy', '<h2>1. Introduction</h2>
<p>At ' . $company_name . ', we are committed to protecting your privacy. This policy explains how we collect, use, and protect your personal information.</p>

<h2>2. Information We Collect</h2>
<p>We collect information you provide during registration, including email address, name, and payment information. We also collect usage data such as viewing history and preferences.</p>

<h2>3. How We Use Your Information</h2>
<p>We use your information to: provide and personalize our service, process payments, send service-related notifications, and improve our platform.</p>

<h2>4. Information Sharing</h2>
<p>We do not sell your personal information. We may share information with service providers who help us operate, under strict privacy agreements.</p>

<h2>5. Data Security</h2>
<p>We use industry-standard security measures to protect your information, including encryption and secure servers.</p>

<h2>6. Your Rights</h2>
<p>You have the right to access, correct, or delete your personal information. Contact us to exercise these rights.</p>

<h2>7. Cookies</h2>
<p>We use cookies to improve your experience. You can manage cookie settings in your browser.</p>

<h2>8. Policy Changes</h2>
<p>We may update this policy from time to time. You will be notified of significant changes.</p>

<h2>9. Contact</h2>
<p>For privacy inquiries, contact us at: ' . $support_email . '</p>
<p>' . $company_name . '<br>' . nl2br($company_address) . '</p>'];

	$pages[] = ['privacy', 'de', 'Datenschutzerklärung', '<h2>1. Einleitung</h2>
<p>Bei ' . $company_name . ' ist der Schutz Ihrer Privatsphäre wichtig. Diese Richtlinie erklärt, wie wir Ihre Daten erheben und verwenden.</p>

<h2>2. Erhobene Daten</h2>
<p>Wir erheben Registrierungsdaten (E-Mail, Name, Zahlungsinformationen) und Nutzungsdaten (Wiedergabeverlauf, Präferenzen).</p>

<h2>3. Verwendung</h2>
<p>Wir nutzen Ihre Daten für: Bereitstellung des Dienstes, Zahlungsabwicklung, Benachrichtigungen und Verbesserungen.</p>

<h2>4. Weitergabe</h2>
<p>Wir verkaufen keine persönlichen Daten. Dienstleister erhalten nur notwendige Daten unter strengen Datenschutzvereinbarungen.</p>

<h2>5. Sicherheit</h2>
<p>Wir verwenden branchenübliche Sicherheitsmaßnahmen wie Verschlüsselung.</p>

<h2>6. Ihre Rechte</h2>
<p>Sie haben das Recht auf Auskunft, Berichtigung und Löschung Ihrer Daten.</p>

<h2>7. Cookies</h2>
<p>Wir verwenden Cookies. Sie können diese in Ihrem Browser verwalten.</p>

<h2>8. Änderungen</h2>
<p>Wir können diese Richtlinie aktualisieren und werden Sie über wesentliche Änderungen informieren.</p>

<h2>9. Kontakt</h2>
<p>Datenschutzanfragen: ' . $support_email . '</p>
<p>' . $company_name . '<br>' . nl2br($company_address) . '</p>'];

	// =========================================================================
	// ABOUT US
	// =========================================================================
	
	$pages[] = ['about', 'en', 'About Us', '<h2>Our Mission</h2>
<p>We believe everyone should have access to quality entertainment. Our mission is to deliver a seamless streaming experience with content from around the world.</p>

<h2>What We Offer</h2>
<ul>
<li><strong>Unlimited Viewing</strong> - Access to thousands of movies and series</li>
<li><strong>HD Quality</strong> - Crystal clear video on all your devices</li>
<li><strong>Multiple Devices</strong> - Watch on TV, computer, tablet, or phone</li>
<li><strong>Personalized Recommendations</strong> - Content tailored to your taste</li>
</ul>

<h2>Our Team</h2>
<p>We are a passionate team of entertainment enthusiasts, technologists, and storytellers committed to creating the best streaming experience.</p>

<h2>Contact Us</h2>
<p>Have questions or feedback? We would love to hear from you.</p>
<p>' . $company_name . '<br>' . nl2br($company_address) . '</p>'];

	$pages[] = ['about', 'de', 'Über uns', '<h2>Unsere Mission</h2>
<p>Wir glauben, dass jeder Zugang zu qualitativ hochwertiger Unterhaltung haben sollte. Unsere Mission ist es, ein nahtloses Streaming-Erlebnis mit Inhalten aus aller Welt zu bieten.</p>

<h2>Was wir bieten</h2>
<ul>
<li><strong>Unbegrenztes Streaming</strong> - Zugang zu tausenden Filmen und Serien</li>
<li><strong>HD-Qualität</strong> - Kristallklares Video auf allen Geräten</li>
<li><strong>Mehrere Geräte</strong> - Schauen Sie auf TV, Computer, Tablet oder Handy</li>
<li><strong>Personalisierte Empfehlungen</strong> - Inhalte nach Ihrem Geschmack</li>
</ul>

<h2>Unser Team</h2>
<p>Wir sind ein leidenschaftliches Team aus Unterhaltungsenthusiasten, Technologen und Geschichtenerzählern.</p>

<h2>Kontakt</h2>
<p>Haben Sie Fragen oder Feedback? Wir freuen uns von Ihnen zu hören.</p>
<p>' . $company_name . '<br>' . nl2br($company_address) . '</p>'];

	return $pages;
}

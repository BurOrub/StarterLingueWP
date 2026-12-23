<?php
/**
 * Testi della finestra "Visualizza dettagli" (pagina Plugin e Aggiornamenti), in italiano e in inglese.
 * Si sceglie la lingua dell'utente: italiano se il suo pannello è in italiano, altrimenti inglese.
 *
 * @package Starter_Lingue
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'it' => array(
		'description'  => '<p><strong>Orub Lingue</strong> rende il sito multilingua senza WPML. Ogni pagina, articolo, progetto, immobile o prodotto resta <strong>un solo contenuto</strong>: la traduzione è collegata all\'originale e ha il suo indirizzo (<code>/en/…</code>, <code>/de/…</code>).</p>
<h3>Cosa fa</h3>
<ul>
<li><strong>Lingue:</strong> si accendono da <em>Personalizza → Opzioni → Traduzioni</em> e il selettore compare nell\'header. Disponibili: italiano, inglese, francese, tedesco, spagnolo, portoghese, olandese, polacco, rumeno, russo, ucraino, ceco, svedese, danese, cinese, giapponese e arabo (pagina da destra a sinistra).</li>
<li><strong>Pagine e schede:</strong> il riquadro <em>Traduzioni</em> nell\'editor crea la traduzione partendo da una copia o da zero. Quando l\'originale cambia, ricevi l\'elenco delle modifiche da riportare.</li>
<li><strong>Tutti gli altri testi</strong> (menu, header, footer, moduli, categorie, negozio, banner dei cookie): <em>Aspetto → Testi tradotti</em>, originale a sinistra e traduzione a destra.</li>
<li><strong>Immagini:</strong> testo alternativo, titolo, didascalia e descrizione per ogni lingua, dalla Libreria media.</li>
<li><strong>Bandierine nella barra nera:</strong> scegli una lingua e gli elenchi del pannello mostrano solo le voci tradotte, con il titolo tradotto.</li>
<li><strong>File per il traduttore:</strong> esporta tutti i testi in un file CSV (anche titoli, indirizzi e descrizioni di Yoast), lo mandi a chi traduce e lo ricarichi. Le pagine che mancano si creano in bozza.</li>
<li><strong>Motori di ricerca:</strong> indirizzi tradotti, lingua della pagina, <code>hreflang</code>, sitemap, titoli e descrizioni di Yoast per ogni lingua.</li>
<li><strong>WooCommerce:</strong> prodotti, carrello, pagamento, account ed email al cliente nella lingua dell\'ordine.</li>
</ul>
<h3>Il progetto</h3>
<p>Fa parte di <strong>Orub Starter</strong>, il sistema per costruire siti WordPress ideato e sviluppato da <a href="https://buranidenis.com">Denis Burani</a>: Orub Starter Theme, Orub Child Theme e i plugin Orub Blocks, Orub Live, Orub Security e Orub Lingue.</p>',
		'installation' => '<ol>
<li>Con Orub Starter Theme attivo, vai in <em>Aspetto → Installa plugin</em> e installa <strong>Orub Lingue</strong>: è tra i consigliati.</li>
<li>In alternativa scarica <code>starter-lingue.zip</code> dall\'ultima release su GitHub e caricalo da <em>Plugin → Aggiungi nuovo → Carica plugin</em>.</li>
<li>Attiva il plugin e accendi le lingue da <em>Personalizza → Opzioni → Traduzioni</em>.</li>
</ol>
<p><strong>Requisiti:</strong> Orub Starter Theme 1.0.15 o successivo e Orub Blocks 0.3.3 o successivo. Per modificare le traduzioni dal sito serve Orub Live 0.2.3 o successivo. Con WPML attivo il plugin resta spento.</p>
<p><strong>Aggiornamenti:</strong> arrivano da GitHub come per un plugin normale, con la notifica in <em>Bacheca → Aggiornamenti</em>.</p>',
		'faq'          => '<h4>Serve su tutti i siti?</h4>
<p>No, solo su quelli in più lingue. Senza altre lingue accese carica solo le impostazioni e il sito resta com\'è.</p>
<h4>Le traduzioni compaiono come pagine in più?</h4>
<p>No. La traduzione è collegata all\'originale: negli elenchi vedi una sola voce, con le bandierine per ogni lingua.</p>
<h4>Come mando i testi a un traduttore?</h4>
<p>Da <em>Personalizza → Opzioni → Traduzioni</em> esporta il file CSV, mandalo e ricaricalo con <em>Importa</em>. Se lo modifichi con Excel, salvalo come <em>CSV UTF-8</em>.</p>
<h4>Posso usarlo insieme a WPML?</h4>
<p>No: se WPML è attivo, Orub Lingue resta spento per non fare doppio lavoro.</p>
<h4>Funziona con altri temi?</h4>
<p>È pensato per Orub Starter Theme e ne usa le funzioni.</p>',
		'changelog'    => '<h4>0.5.9</h4><ul><li>Pannello del plugin in inglese quando WordPress non è in italiano.</li></ul><h4>0.5.8</h4><ul><li>Gli indirizzi degli immobili con "solo la zona" non si trovano più con la ricerca nelle traduzioni.</li><li>I link scritti nei testi verso Blog, Shop e pagine figlie del Portfolio portano alla pagina nella lingua giusta.</li><li>Arabo: direzione del testo corretta anche senza pacchetto lingua.</li><li>Bozze di traduzione e contenuti con password meglio protetti.</li></ul>
<h4>0.5.7</h4><ul><li>La ricerca degli immobili comprende lo Stato dei lavori tradotto.</li></ul>
<h4>0.5.6</h4><ul><li>Finestra dei dettagli completa, in italiano e in inglese: descrizione, installazione, domande frequenti e novità.</li></ul>
<h4>0.5.5</h4><ul><li>Bandierine nella barra nera del pannello per vedere solo le voci tradotte in una lingua.</li><li>Nuovo nome Orub Lingue, con icona e banner.</li></ul>
<h4>0.5.4</h4><ul><li>Esporta e importa con una colonna per lingua, anche tutte insieme, compresi indirizzi e descrizioni di Yoast.</li></ul>
<h4>0.5.3</h4><ul><li>Esporta e importa in CSV. Le immagini si traducono solo dalla Libreria media.</li></ul>
<h4>0.5.2</h4><ul><li>"Verifica di nuovo" trova subito la versione nuova.</li></ul>
<h4>0.5.1</h4><ul><li>Cinese, giapponese e arabo, con la pagina da destra a sinistra.</li></ul>
<h4>0.5.0</h4><ul><li>Prima versione.</li></ul>',
	),
	'en' => array(
		'description'  => '<p><strong>Orub Lingue</strong> makes the site multilingual without WPML. Every page, post, project, property or product stays <strong>one single content</strong>: the translation is attached to the original and has its own address (<code>/en/…</code>, <code>/de/…</code>).</p>
<h3>What it does</h3>
<ul>
<li><strong>Languages:</strong> turned on in <em>Customize → Options → Traduzioni</em>; the switcher appears in the header. Available: Italian, English, French, German, Spanish, Portuguese, Dutch, Polish, Romanian, Russian, Ukrainian, Czech, Swedish, Danish, Chinese, Japanese and Arabic (right-to-left page).</li>
<li><strong>Pages and records:</strong> the <em>Traduzioni</em> box in the editor creates the translation from a copy or from scratch. When the original changes, you get the list of changes to bring over.</li>
<li><strong>All the other texts</strong> (menu, header, footer, forms, categories, shop, cookie banner): <em>Appearance → Testi tradotti</em>, original on the left and translation on the right.</li>
<li><strong>Images:</strong> alternative text, title, caption and description for each language, in the Media Library.</li>
<li><strong>Flags in the admin bar:</strong> pick a language and the admin lists show only the translated items, with the translated title.</li>
<li><strong>File for the translator:</strong> export all the texts to a CSV file (titles, addresses and Yoast descriptions included), send it to the translator and load it back. Missing pages are created as drafts.</li>
<li><strong>Search engines:</strong> translated addresses, page language, <code>hreflang</code>, sitemap, Yoast titles and descriptions for each language.</li>
<li><strong>WooCommerce:</strong> products, cart, checkout, account and customer emails in the language of the order.</li>
</ul>
<h3>The project</h3>
<p>Part of <strong>Orub Starter</strong>, the system for building WordPress sites designed and developed by <a href="https://buranidenis.com">Denis Burani</a>: Orub Starter Theme, Orub Child Theme and the Orub Blocks, Orub Live, Orub Security and Orub Lingue plugins.</p>',
		'installation' => '<ol>
<li>With Orub Starter Theme active, go to <em>Appearance → Install Plugins</em> and install <strong>Orub Lingue</strong>: it is among the recommended ones.</li>
<li>Or download <code>starter-lingue.zip</code> from the latest release on GitHub and upload it in <em>Plugins → Add New → Upload Plugin</em>.</li>
<li>Activate the plugin and turn the languages on in <em>Customize → Options → Traduzioni</em>.</li>
</ol>
<p><strong>Requires:</strong> Orub Starter Theme 1.0.15 or later and Orub Blocks 0.3.3 or later. To edit translations from the site you need Orub Live 0.2.3 or later. If WPML is active the plugin stays off.</p>
<p><strong>Updates:</strong> they come from GitHub like for a normal plugin, with the notice in <em>Dashboard → Updates</em>.</p>',
		'faq'          => '<h4>Do I need it on every site?</h4>
<p>No, only on multilingual sites. With no extra language on it loads only its settings and the site does not change.</p>
<h4>Do translations show up as extra pages?</h4>
<p>No. The translation is attached to the original: the lists show one item, with a flag for each language.</p>
<h4>How do I send the texts to a translator?</h4>
<p>In <em>Customize → Options → Traduzioni</em> export the CSV file, send it and load it back with <em>Importa</em>. If you edit it in Excel, save it as <em>CSV UTF-8</em>.</p>
<h4>Can I use it together with WPML?</h4>
<p>No: when WPML is active, Orub Lingue stays off so the two do not clash.</p>
<h4>Does it work with other themes?</h4>
<p>It is made for Orub Starter Theme and uses its functions.</p>',
		'changelog'    => '<h4>0.5.9</h4><ul><li>Plugin screens in English when WordPress is not in Italian.</li></ul><h4>0.5.8</h4><ul><li>Addresses of properties showing "only the area" can no longer be found through the translated search.</li><li>Links in texts to Blog, Shop and Portfolio child pages go to the page in the right language.</li><li>Arabic: correct text direction even without the language pack.</li><li>Better protection for draft translations and password-protected content.</li></ul>
<h4>0.5.7</h4><ul><li>Property search includes the translated construction status.</li></ul>
<h4>0.5.6</h4><ul><li>Complete details window, in Italian and English: description, installation, FAQ and changes.</li></ul>
<h4>0.5.5</h4><ul><li>Flags in the admin bar to see only the items translated into one language.</li><li>New name Orub Lingue, with icon and banner.</li></ul>
<h4>0.5.4</h4><ul><li>Export and import with one column per language, also all together, addresses and Yoast descriptions included.</li></ul>
<h4>0.5.3</h4><ul><li>Export and import as CSV. Images are translated only in the Media Library.</li></ul>
<h4>0.5.2</h4><ul><li>"Check again" finds the new version right away.</li></ul>
<h4>0.5.1</h4><ul><li>Chinese, Japanese and Arabic, with the right-to-left page.</li></ul>
<h4>0.5.0</h4><ul><li>First version.</li></ul>',
	),
);

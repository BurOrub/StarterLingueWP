# Orub Lingue

**English** · [Italiano](#italiano)

Multilingual sites for the [Orub Starter Theme](https://github.com/BurOrub/StarterThemeWP), without WPML. Each page, post, project, property or product stays **one single content with one ID**; the translation is attached to it and has its own address (`/en/…`, `/de/…`).

- **Languages**: *Customize → Options → Traduzioni*. Turn a language on and the switcher appears in the header. With no extra language on, the plugin loads only its settings and the site does not change.
- **Available languages**: Italian, English, French, German, Spanish, Portuguese, Dutch, Polish, Romanian, Russian, Ukrainian, Czech, Swedish, Danish, Chinese, Japanese and Arabic. Arabic turns the page right to left by itself.
- **Pages and posts**: the *Traduzioni* box in the editor creates the translation as a copy of the original, to be translated in the normal editor. When the original changes you get a notice with the list of changes, to import one by one.
- **Language in the admin bar**: pick a language from the flags in the black bar and the lists of pages, posts, projects, properties and products show only the items translated into it, with the translated title; *Tutte le lingue* removes the filter.
- **Everything else** (menu, header, footer, forms, categories, cookie banner, shop texts): *Appearance → Testi tradotti*, original on the left and translation on the right.
- **Images**: alternative text, title, caption and description for each language, in the Media Library.
- **Export / import**: a CSV file with all the texts (or only the missing ones), addresses and Yoast descriptions included, with one column per language (one or all together), to send to a translator and load back: missing pages are created as drafts, the others are updated. A missing Yoast description can be written straight in the file, in the main language too (it never replaces an existing one). It opens in Excel, Numbers, LibreOffice and Google Sheets; save it as *CSV UTF-8*.
- **SEO**: translated addresses, page language (`<html lang>`), `hreflang`, sitemap and Yoast titles and descriptions for each language.
- **WooCommerce**: products, attributes, cart, checkout, account and customer emails in the language of the order.
- **Good to know**: the theme's fixed texts (buttons, shop, cookie banner) come ready in English and German; in the other languages they show in English until you translate them in *Testi tradotti*. The property PDF sheet uses a font with Latin letters only: Chinese, Japanese, Arabic and Cyrillic characters do not print there.
- **Requires**: the Orub Starter Theme 1.0.15+, Orub Blocks 0.3.3+ and, for editing from the site, Orub Live 0.2.3+. It stays off if WPML is active.
- **Install**: download the latest [release](../../releases/latest) (`starter-lingue.zip`), upload it in *Plugins → Add New → Upload*, activate.
- **Updates**: the plugin checks the latest release of this repository (every 6 hours) and WordPress shows the usual update notice. To turn it off: `define( 'STARTER_LINGUE_UPDATE_REPO', '' );` in `wp-config.php`.

---

## Italiano

Siti in più lingue per lo [Orub Starter Theme](https://github.com/BurOrub/StarterThemeWP), senza WPML. Ogni pagina, articolo, progetto, immobile o prodotto resta **un solo contenuto con un solo ID**; la traduzione è collegata e ha il suo indirizzo (`/en/…`, `/de/…`).

- **Lingue**: *Personalizza → Opzioni → Traduzioni*. Accendi una lingua e il selettore compare nell'header. Senza altre lingue accese il plugin carica solo le impostazioni e il sito resta com'è.
- **Lingue disponibili**: italiano, inglese, francese, tedesco, spagnolo, portoghese, olandese, polacco, rumeno, russo, ucraino, ceco, svedese, danese, cinese, giapponese e arabo. Con l'arabo la pagina si gira da sola da destra a sinistra.
- **Pagine e articoli**: il riquadro *Traduzioni* nell'editor crea la traduzione come copia dell'originale, da tradurre nell'editor normale. Quando l'originale cambia arriva un avviso con l'elenco delle modifiche, da importare una per una.
- **Lingua nella barra nera**: scegli una lingua dalle bandierine nella barra in alto e gli elenchi di pagine, articoli, progetti, immobili e prodotti mostrano solo le voci tradotte in quella lingua, con il titolo tradotto; *Tutte le lingue* toglie il filtro.
- **Tutto il resto** (menu, header, footer, moduli, categorie, banner dei cookie, testi del negozio): *Aspetto → Testi tradotti*, originale a sinistra e traduzione a destra.
- **Immagini**: testo alternativo, titolo, didascalia e descrizione per ogni lingua, dalla Libreria media.
- **Esporta / importa**: un file CSV con tutti i testi (o solo quelli mancanti), compresi indirizzi e descrizioni di Yoast, con una colonna per lingua (una sola o tutte insieme), da mandare a chi traduce e ricaricare: le pagine che mancano si creano in bozza, le altre si aggiornano. Una descrizione di Yoast che manca si può scrivere direttamente nel file, anche nella lingua principale (non sostituisce mai quella che c'è già). Si apre con Excel, Numbers, LibreOffice e Fogli Google; va salvato come *CSV UTF-8*.
- **SEO**: indirizzi tradotti, lingua della pagina (`<html lang>`), `hreflang`, sitemap, titoli e descrizioni di Yoast per ogni lingua.
- **WooCommerce**: prodotti, attributi, carrello, pagamento, account ed email al cliente nella lingua dell'ordine.
- **Da sapere**: i testi fissi del tema (pulsanti, negozio, banner dei cookie) sono già pronti in inglese e tedesco; nelle altre lingue escono in inglese finché non li traduci in *Testi tradotti*. La scheda PDF degli immobili usa un font con le sole lettere latine: cinese, giapponese, arabo e cirillico lì non si stampano.
- **Richiede**: Orub Starter Theme 1.0.15 o successivo, Orub Blocks 0.3.3 e, per modificare dal sito, Orub Live 0.2.3. Resta spento se WPML è attivo.
- **Installazione**: scarica l'ultima [release](../../releases/latest) (`starter-lingue.zip`), caricala da *Plugin → Aggiungi nuovo → Carica*, attiva.
- **Aggiornamenti**: il plugin controlla l'ultima release di questo repository (ogni 6 ore) e WordPress mostra la notifica normale. Per spegnerlo: `define( 'STARTER_LINGUE_UPDATE_REPO', '' );` in `wp-config.php`.

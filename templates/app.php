<?php
/**
 * Futterbuddy app shell markup.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div id="fb-app" class="fb-app" aria-live="polite">
	<header class="fb-topbar">
		<div class="fb-brand">Futterbuddy</div>
		<button type="button" class="fb-icon-btn" id="fb-btn-settings" aria-label="Einstellungen">
			<svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true">
				<path fill="currentColor" d="M19.14 12.94c.04-.31.06-.63.06-.94s-.02-.63-.06-.94l2.03-1.58a.5.5 0 0 0 .12-.64l-1.92-3.32a.5.5 0 0 0-.6-.22l-2.39.96a7.07 7.07 0 0 0-1.63-.94l-.36-2.54a.5.5 0 0 0-.5-.42h-3.84a.5.5 0 0 0-.5.42l-.36 2.54c-.58.23-1.12.54-1.63.94l-2.39-.96a.5.5 0 0 0-.6.22L2.77 8.84a.5.5 0 0 0 .12.64l2.03 1.58c-.04.31-.06.63-.06.94s.02.63.06.94l-2.03 1.58a.5.5 0 0 0-.12.64l1.92 3.32c.14.24.43.34.68.22l2.39-.96c.5.4 1.05.72 1.63.94l.36 2.54c.05.24.26.42.5.42h3.84c.24 0 .45-.18.5-.42l.36-2.54c.58-.22 1.13-.54 1.63-.94l2.39.96c.25.12.54.02.68-.22l1.92-3.32a.5.5 0 0 0-.12-.64l-2.03-1.58zM12 15.5A3.5 3.5 0 1 1 12 8a3.5 3.5 0 0 1 0 7.5z"/>
			</svg>
		</button>
	</header>

	<main class="fb-main">
		<section class="fb-section fb-active-section" aria-label="Aufgestelltes Futter">
			<div id="fb-active-grid" class="fb-tile-grid"></div>
			<button type="button" class="fb-fab" id="fb-btn-add" aria-label="Futter aufstellen">
				<svg viewBox="0 0 24 24" width="36" height="36" aria-hidden="true">
					<path fill="currentColor" d="M19 13H13v6h-2v-6H5v-2h6V5h2v6h6v2z"/>
				</svg>
			</button>
		</section>

		<section class="fb-section fb-history-section" aria-label="Historie">
			<h2 class="fb-section-title" id="fb-history-title">Letzte 48 Stunden</h2>
			<div id="fb-history-list" class="fb-history-list"></div>
		</section>
	</main>

	<!-- Panels / sheets -->
	<div id="fb-overlay" class="fb-overlay" hidden></div>

	<aside id="fb-panel-foods" class="fb-panel" hidden aria-hidden="true">
		<div class="fb-panel-header">
			<button type="button" class="fb-text-btn fb-back" data-close>Zurück</button>
			<h2>Futter</h2>
			<button type="button" class="fb-text-btn" id="fb-btn-new-food">Neu</button>
		</div>
		<div id="fb-foods-list" class="fb-foods-list"></div>
	</aside>

	<aside id="fb-panel-food-form" class="fb-panel" hidden aria-hidden="true">
		<div class="fb-panel-header">
			<button type="button" class="fb-text-btn fb-back" id="fb-food-form-back">Zurück</button>
			<h2 id="fb-food-form-title">Neues Futter</h2>
			<span></span>
		</div>
		<form id="fb-food-form" class="fb-form">
			<input type="hidden" name="id" id="fb-food-id" value="">
			<label class="fb-field">
				<span>Name</span>
				<input type="text" name="name" id="fb-food-name" required maxlength="191" autocomplete="off">
			</label>
			<label class="fb-field">
				<span>Gramm in der Packung</span>
				<input type="number" name="pack_grams" id="fb-food-grams" required min="1" inputmode="numeric">
			</label>
			<label class="fb-field">
				<span>Darf stehen (Minuten)</span>
				<select name="max_stand_minutes" id="fb-food-stand"></select>
			</label>
			<label class="fb-field">
				<span>Hinweis</span>
				<textarea name="note" id="fb-food-note" rows="3" placeholder="z. B. Immer mit einem kleinen Schluck Wasser glatt rühren"></textarea>
			</label>
			<fieldset class="fb-field">
				<legend>Mengenoptionen</legend>
				<div id="fb-portion-checks" class="fb-check-grid"></div>
			</fieldset>
			<div class="fb-field">
				<span>Foto</span>
				<div class="fb-photo-row">
					<div id="fb-photo-preview" class="fb-photo-preview" aria-hidden="true"></div>
					<label class="fb-btn fb-btn-secondary fb-file-label">
						Foto aufnehmen / hochladen
						<input type="file" id="fb-food-photo" accept="image/*" capture="environment" hidden>
					</label>
				</div>
				<input type="hidden" name="image_attachment_id" id="fb-food-image-id" value="">
			</div>
			<div class="fb-form-actions">
				<button type="submit" class="fb-btn fb-btn-primary" id="fb-food-save">Speichern</button>
				<button type="button" class="fb-btn fb-btn-danger" id="fb-food-delete" hidden>Löschen</button>
			</div>
		</form>
	</aside>

	<aside id="fb-panel-pick" class="fb-panel" hidden aria-hidden="true">
		<div class="fb-panel-header">
			<button type="button" class="fb-text-btn fb-back" data-close>Zurück</button>
			<h2 id="fb-pick-title">Futter wählen</h2>
			<span></span>
		</div>
		<div id="fb-pick-list" class="fb-tile-grid fb-tile-grid--pick"></div>
	</aside>

	<aside id="fb-panel-put" class="fb-panel" hidden aria-hidden="true">
		<div class="fb-panel-header">
			<button type="button" class="fb-text-btn fb-back" id="fb-put-back">Zurück</button>
			<h2>Aufstellen</h2>
			<span></span>
		</div>
		<div id="fb-put-detail" class="fb-put-detail"></div>
		<div class="fb-field">
			<span>Menge</span>
			<div id="fb-put-portions" class="fb-portion-pills"></div>
		</div>
		<button type="button" class="fb-btn fb-btn-primary fb-btn-block" id="fb-btn-put-out" disabled>Futter aufgestellt</button>
	</aside>

	<aside id="fb-sheet-dispose" class="fb-sheet" hidden aria-hidden="true">
		<div class="fb-sheet-handle"></div>
		<h2 class="fb-sheet-title">Wie viel wurde gefressen?</h2>
		<p id="fb-dispose-food-name" class="fb-sheet-sub"></p>
		<div id="fb-dispose-levels" class="fb-dispose-grid"></div>
		<button type="button" class="fb-text-btn fb-sheet-cancel" data-close>Abbrechen</button>
	</aside>

	<div id="fb-snackbar" class="fb-snackbar" hidden>
		<span id="fb-snackbar-text"></span>
		<button type="button" class="fb-snackbar-action" id="fb-snackbar-undo">Rückgängig</button>
	</div>
</div>

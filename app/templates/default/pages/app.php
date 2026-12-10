<?php
$headTitle = '';
$headPlugin = true;
// openpgp (~540K) et tinymce (~500K) chargés à la demande via js/lazy.js
$headExtra = <<<'HTML'
	<style>
	/* Splash de démarrage : HTML/CSS pur affiché dès le 1er paint (avant
	   knockout.js), retiré en fondu par app.js une fois l'interface prête.
	   z-index au-dessus du plus haut niveau Bootstrap (toast = 1090). */
	#app-splash {
		position: fixed; inset: 0; z-index: 2000;
		display: flex; flex-direction: column;
		align-items: center; justify-content: center; gap: 1rem;
		background: var(--bs-body-bg); color: var(--bs-body-color);
		/* visibility flip discret en fin de fondu : le compositeur ne peut
		   pas rejouer une frame à pleine opacité (flash fantôme) au remove(). */
		transition: opacity .25s ease, visibility 0s linear .25s;
	}
	#app-splash.done { opacity: 0; visibility: hidden; pointer-events: none; }
	@media (prefers-reduced-motion: reduce) {
		#app-splash { transition: none; }
	}
	</style>
HTML;
require $partial('_head');
?>
<body>
<div id="app-splash" role="status">
	<div class="brand-logo"><?= htmlspecialchars($app->config()->get('app_name')) ?></div>
	<div class="spinner-border text-primary" aria-hidden="true"></div>
	<div class="text-body-secondary small"><?= $t('common.loading') ?></div>
</div>
<noscript><style>#app-splash{display:none}</style></noscript>
<div class="app-shell">
	<!-- Barre supérieure -->
	<nav class="navbar navbar-dark px-3">
		<span class="navbar-brand mb-0"><?= htmlspecialchars($app->config()->get('app_name')) ?></span>
		<div class="d-flex align-items-center gap-3">
			<div class="dropdown">
				<button class="btn btn-sm btn-outline-light dropdown-toggle" type="button" data-bs-toggle="dropdown">
					<i class="fa-solid fa-circle-user me-1"></i><span data-bind="text: user() && user().email"></span>
				</button>
				<ul class="dropdown-menu dropdown-menu-end">
					<!-- ko foreach: accounts -->
					<li><a class="dropdown-item" href="#"
						data-bind="click: $parent.switchAccount, css: { active: active }, attr: { 'aria-current': active ? 'true' : null }">
						<span data-bind="text: email"></span>
						<span class="badge text-bg-info ms-1" data-bind="visible: auth && auth !== 'password', text: auth"></span>
					</a></li>
					<!-- /ko -->
					<!-- ko if: features().accounts !== false -->
					<li><hr class="dropdown-divider"></li>
					<li><a class="dropdown-item" href="#" data-bind="click: addAccount">
						<i class="fa-solid fa-plus me-1"></i><?= $t('app.add_account') ?>
					</a></li>
					<li><a class="dropdown-item" href="#/@settings/accounts">
						<i class="fa-solid fa-envelopes-bulk me-1"></i><?= $t('app.manage_accounts') ?>
					</a></li>
					<!-- /ko -->
				</ul>
			</div>
			<button class="btn btn-sm btn-icon btn-outline-light" data-bind="click: openSettings, tooltip: 'app.settings'">
				<i class="fa-solid fa-gear"></i>
			</button>
			<button class="btn btn-sm btn-icon btn-outline-light" type="button" data-bs-toggle="modal" data-bs-target="#shortcuts-modal">
				<i class="fa-solid fa-keyboard" data-bind="tooltip: 'app.shortcuts'"></i>
			</button>
			<button class="btn btn-sm btn-icon btn-outline-light" data-bind="click: logout, tooltip: 'app.logout'">
				<i class="fa-solid fa-right-from-bracket"></i>
			</button>
		</div>
	</nav>

	<div class="app-main" data-bind="with: $root, visible: view() === 'mail',
		style: gridTemplate, css: { 'layout-vertical': layout() === 'vertical' }" style="display:none">
<?php require $partial('app/mail-folders'); ?>
<?php require $partial('app/mail-list'); ?>
<?php require $partial('app/mail-view'); ?>
	</div>

<?php require $partial('app/settings'); ?>
<?php require $partial('app/modals'); ?>
</div>

<!-- Pagination prev/next partagée (liste messages, contacts) :
     data = {prev, next : handlers ; page, total : observables} -->
<script type="text/html" id="pager-tpl">
	<button class="btn btn-sm btn-icon btn-outline-secondary"
		data-bind="click: prev, disable: page() <= 1, tooltip: 'app.page_prev',
			attr: { 'aria-label': $root.t('app.page_prev') }">
		<i class="fa-solid fa-chevron-left"></i>
	</button>
	<span class="btn btn-outline-secondary disabled" data-bind="text: page() + ' / ' + total()"></span>
	<button class="btn btn-sm btn-icon btn-outline-secondary"
		data-bind="click: next, disable: page() >= total(), tooltip: 'app.page_next',
			attr: { 'aria-label': $root.t('app.page_next') }">
		<i class="fa-solid fa-chevron-right"></i>
	</button>
</script>

<!-- Champ destinataires To/Cc/Bcc du compose (chips + input + suggestions) :
     data = {field:'to'|'cc'|'bcc', inputId, ph (clé i18n), chips, text,
     show (observable de dépliage Cc/Cci, null pour To toujours visible)} ;
     le contexte parent est le ComposeVM. -->
<script type="text/html" id="addr-field-tpl">
	<div class="mb-2 position-relative" style="display:none"
		data-bind="visible: !show || show() || !!chips().length || !!text()">
		<div class="form-control form-control-sm addr-field d-flex flex-wrap align-items-center gap-1"
			data-bind="click: () => document.getElementById(inputId).focus()">
			<!-- ko foreach: chips -->
			<span class="addr-chip" data-bind="css:{'addr-chip-invalid':!!$data.invalid}, attr:{title:email}">
				<span data-bind="text: name || email"></span>
				<button type="button" class="addr-chip-x" title="<?= $t('common.delete') ?>"
					data-bind="click: () => $parents[1].removeChip($parent.field, $data)"><i class="fa-solid fa-xmark"></i></button>
			</span>
			<!-- /ko -->
			<input class="addr-input" type="text" autocomplete="off"
				data-bind="attr:{ id: inputId, placeholder: $root.t(ph) },
					value: text, valueUpdate: 'input', event: {
					input: () => $parent.onAddrInput(field),
					keydown: (d,e) => $parent.onAddrKey(field, e),
					blur: $parent.onAddrBlur }">
		</div>
		<div class="list-group compose-suggestions position-absolute w-100 shadow" style="z-index:1055" role="listbox"
			data-bind="foreach: $parent.suggestions,
				visible: $parent.suggestField()===field && $parent.suggestions().length">
			<a class="list-group-item list-group-item-action py-1 small" href="#" role="option"
				data-bind="event:{mousedown:(d,e)=>{e.preventDefault();$parents[1].applySuggestion($parent.field,$data);}},
					css:{active:$index()===$parents[1].suggestIndex()},
					text: $data.group ? $root.t('compose.group', {name: $data.group, n: $data.count}) : ($data.name ? $data.name + ' - ' : '') + $data.email"></a>
		</div>
	</div>
</script>

<?php
$scriptsKo = true;
$scriptsBs = true;
$scriptsModule = 'js/dist/app.js';
require $partial('_scripts');
?>
</body>
</html>

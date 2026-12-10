	<!-- Vue paramètres -->
	<div class="container-fluid py-3" data-bind="visible: view() === 'settings', with: settings" style="display:none">
		<div class="d-flex justify-content-between align-items-center mb-3">
			<h4 class="mb-0"><?= $t('app.settings') ?></h4>
			<div class="d-flex gap-2">
				<?php if ($sponsorUrl !== ''): ?>
				<a class="btn btn-sm btn-outline-secondary" href="<?= htmlspecialchars($sponsorUrl) ?>" target="_blank" rel="noopener"><i class="fa-solid fa-heart"></i> <?= $t('common.sponsor') ?></a>
				<?php endif; ?>
				<button class="btn btn-sm btn-outline-secondary" data-bind="click: () => location.hash = '#/INBOX'">
					<i class="fa-solid fa-arrow-left"></i> <?= $t('common.back') ?>
				</button>
			</div>
		</div>

		<div class="row">
		<div class="col-12 col-md-3 col-lg-2 mb-3">
			<div class="list-group side-menu sticky-top" style="top:.5rem">
				<div class="side-menu-group"><?= $t('settings.group_prefs') ?></div>
				<a class="list-group-item list-group-item-action" href="#/@settings/general"
					data-bind="css:{active: tab()==='general'}">
					<i class="fa-solid fa-gear fa-fw me-2"></i><?= $t('common.general') ?></a>
				<div class="side-menu-group"><?= $t('settings.group_account') ?></div>
				<!-- ko if: $root.features().accounts !== false -->
				<a class="list-group-item list-group-item-action" href="#/@settings/accounts"
					data-bind="css:{active: tab()==='accounts'}">
					<i class="fa-solid fa-envelopes-bulk fa-fw me-2"></i><?= $t('settings.accounts') ?></a>
				<!-- /ko -->
				<a class="list-group-item list-group-item-action" href="#/@settings/identities"
					data-bind="css:{active: tab()==='identities'}">
					<i class="fa-solid fa-id-card fa-fw me-2"></i><?= $t('settings.identities') ?></a>
				<!-- ko if: $root.features().contacts !== false -->
				<a class="list-group-item list-group-item-action" href="#/@settings/contacts"
					data-bind="css:{active: tab()==='contacts'}">
					<i class="fa-solid fa-address-book fa-fw me-2"></i><?= $t('settings.contacts') ?></a>
				<!-- /ko -->
				<a class="list-group-item list-group-item-action" href="#/@settings/folders"
					data-bind="css:{active: tab()==='folders'}">
					<i class="fa-solid fa-folder-tree fa-fw me-2"></i><?= $t('settings.folders') ?></a>
				<!-- ko if: $root.features().accounts !== false -->
				<a class="list-group-item list-group-item-action" href="#/@settings/oauthapps"
					data-bind="css:{active: tab()==='oauthapps'}">
					<i class="fa-solid fa-fingerprint fa-fw me-2"></i><?= $t('settings.oauth_apps') ?></a>
				<!-- /ko -->
				<div class="side-menu-group"><?= $t('settings.group_messaging') ?></div>
				<a class="list-group-item list-group-item-action" href="#/@settings/responses"
					data-bind="css:{active:tab()==='responses'}"><i class="fa-solid fa-message fa-fw me-2"></i><?= $t('settings.responses') ?></a>
				<a class="list-group-item list-group-item-action" href="#/@settings/filters"
					data-bind="css:{active: tab()==='filters'}">
					<i class="fa-solid fa-filter fa-fw me-2"></i><?= $t('settings.filters') ?></a>
				<a class="list-group-item list-group-item-action" href="#/@settings/pgp"
					data-bind="css:{active: tab()==='pgp'}">
					<i class="fa-solid fa-key fa-fw me-2"></i>OpenPGP</a>
				<a class="list-group-item list-group-item-action" href="#/@settings/sessions"
					data-bind="css:{active: tab()==='sessions'}">
					<i class="fa-solid fa-laptop fa-fw me-2"></i><?= $t('settings.sessions') ?></a>
				<!-- ko if: pluginTabs().length -->
				<div class="side-menu-group"><?= $t('settings.group_plugins') ?></div>
				<!-- /ko -->
				<!-- ko foreach: pluginTabs -->
				<a class="list-group-item list-group-item-action"
					data-bind="attr:{href:'#/@settings/'+$data.id}, css:{active:$parent.tab()===$data.id}">
					<i class="fa-solid fa-fw me-2" data-bind="css: $data.icon || 'fa-puzzle-piece'"></i>
					<span data-bind="text: $root.t($data.label)"></span></a>
				<!-- /ko -->
			</div>
		</div>
		<div class="col-12 col-md-9 col-lg-10">

		<!-- ko toast: { value: error, variant: 'danger' } --><!-- /ko -->
		<!-- ko toast: { value: saved, variant: 'success', text: 'settings.saved' } --><!-- /ko -->

<?php require $partial('app/settings/general'); ?>
<?php require $partial('app/settings/accounts'); ?>
<?php require $partial('app/settings/identities'); ?>
<?php require $partial('app/settings/folders'); ?>
<?php require $partial('app/settings/oauth'); ?>
<?php require $partial('app/settings/templates'); ?>
<?php require $partial('app/settings/plugintabs'); ?>
<?php require $partial('app/settings/contacts'); ?>
<?php require $partial('app/settings/filters'); ?>
<?php require $partial('app/settings/openpgp'); ?>
<?php require $partial('app/settings/sessions'); ?>
		</div>
		</div>
		</div>
	</div>


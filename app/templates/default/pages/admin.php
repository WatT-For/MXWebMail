<?php
$headTitle = ' - ' . $t('admin.administration');
$headPlugin = false; // vues admin : pas d'injection app.head
require $partial('_head');
?>
<body>
<nav class="navbar navbar-dark bg-dark px-3">
	<span class="navbar-brand mb-0"><?= htmlspecialchars($app->config()->get('app_name')) ?> - <?= $t('admin.administration') ?></span>
	<div>
		<?php if ($sponsorUrl !== ''): ?>
		<a class="btn btn-sm btn-outline-light me-2" href="<?= htmlspecialchars($sponsorUrl) ?>" target="_blank" rel="noopener"><i class="fa-solid fa-heart"></i> <?= $t('common.sponsor') ?></a>
		<?php endif; ?>
		<?php if ($websiteUrl !== ''): ?>
		<a class="btn btn-sm btn-outline-light me-2" href="<?= htmlspecialchars($websiteUrl) ?>" target="_blank" rel="noopener"><i class="fa-solid fa-globe"></i> <?= $t('common.website') ?></a>
		<?php endif; ?>
		<a class="btn btn-sm btn-outline-light me-2" href="<?= $base ?>/"><i class="fa-solid fa-envelope"></i> <?= $t('admin.webmail') ?></a>
		<button class="btn btn-sm btn-outline-light" data-bind="click: logout"><i class="fa-solid fa-right-from-bracket"></i></button>
	</div>
</nav>

<div class="container-fluid py-3">
<div class="row">
	<div class="col-12 col-md-3 col-lg-2 mb-3">
		<div class="list-group side-menu sticky-top" style="top:.5rem">
			<div class="side-menu-group"><?= $t('admin.group_config') ?></div>
			<a class="list-group-item list-group-item-action" href="#/general"
				data-bind="css:{active: tab()==='general'}">
				<i class="fa-solid fa-gear fa-fw me-2"></i><?= $t('common.general') ?></a>
			<a class="list-group-item list-group-item-action" href="#/database"
				data-bind="css:{active: tab()==='database'}">
				<i class="fa-solid fa-database fa-fw me-2"></i><?= $t('admin.database') ?></a>
			<a class="list-group-item list-group-item-action" href="#/features"
				data-bind="css:{active: tab()==='features'}">
				<i class="fa-solid fa-wand-magic-sparkles fa-fw me-2"></i><?= $t('admin.features') ?></a>
			<a class="list-group-item list-group-item-action" href="#/security"
				data-bind="css:{active: tab()==='security'}">
				<i class="fa-solid fa-shield-halved fa-fw me-2"></i><?= $t('admin.security') ?></a>
			<a class="list-group-item list-group-item-action" href="#/logs"
				data-bind="css:{active: tab()==='logs'}">
				<i class="fa-solid fa-list fa-fw me-2"></i><?= $t('admin.logs') ?></a>
			<a class="list-group-item list-group-item-action" href="#/performance"
				data-bind="css:{active: tab()==='performance'}">
				<i class="fa-solid fa-gauge-high fa-fw me-2"></i><?= $t('admin.performance') ?></a>
			<div class="side-menu-group"><?= $t('admin.group_data') ?></div>
			<a class="list-group-item list-group-item-action" href="#/domains"
				data-bind="css:{active: tab()==='domains'}">
				<i class="fa-solid fa-globe fa-fw me-2"></i><?= $t('admin.domains') ?></a>
			<a class="list-group-item list-group-item-action" href="#/users"
				data-bind="css:{active: tab()==='users'}">
				<i class="fa-solid fa-users fa-fw me-2"></i><?= $t('admin.users') ?></a>
			<a class="list-group-item list-group-item-action" href="#/plugins"
				data-bind="css:{active: tab()==='plugins'}">
				<i class="fa-solid fa-puzzle-piece fa-fw me-2"></i><?= $t('admin.plugins') ?></a>
			<a class="list-group-item list-group-item-action" href="#/themes"
				data-bind="css:{active: tab()==='themes'}">
				<i class="fa-solid fa-palette fa-fw me-2"></i><?= $t('admin.themes') ?></a>
			<!-- Pages de niveau supérieur déclarées par les plugins (admin.mounts, section "page") -->
			<!-- ko foreach: adminTabsIn('page') -->
			<a class="list-group-item list-group-item-action"
				data-bind="attr: { href: '#/' + $data.tab }, css: { active: $root.tab() === $data.tab }">
				<i data-bind="attr: { class: 'fa-solid fa-fw me-2 ' + ($data.icon || 'fa-puzzle-piece') }"></i><span data-bind="text: $root.t($data.label || $data.tab)"></span></a>
			<!-- /ko -->
			<a class="list-group-item list-group-item-action" href="#/about"
				data-bind="css:{active: tab()==='about'}">
				<i class="fa-solid fa-circle-info fa-fw me-2"></i><?= $t('admin.about') ?></a>
		</div>
	</div>
	<div class="col-12 col-md-9 col-lg-10">

	<!-- ko toast: { value: error, variant: 'danger' } --><!-- /ko -->
	<!-- ko toast: { value: notice, variant: 'success' } --><!-- /ko -->
	<div class="alert alert-warning" data-bind="visible: maintenance" style="display:none">
		<i class="fa-solid fa-triangle-exclamation"></i> <?= $t('admin.maintenance_active') ?>
	</div>
	<div class="alert alert-warning" data-bind="visible: settings() && settings().writable === false" style="display:none">
		<code>config/config.php</code> <?= $t('admin.config_readonly') ?>
	</div>

	<!-- Chargement initial (bootstrap) -->
	<div class="text-center py-5" data-bind="visible: !settings() && !error()" style="display:none">
		<div class="spinner-border text-secondary" role="status"></div>
	</div>

<?php require $partial('admin/sections-schema'); ?>
<?php require $partial('admin/domains'); ?>
<?php require $partial('admin/users'); ?>
<?php require $partial('admin/user-detail'); ?>
<?php require $partial('admin/plugins'); ?>
<?php require $partial('admin/themes'); ?>
<?php require $partial('admin/security'); ?>
<?php require $partial('admin/logs'); ?>
<?php require $partial('admin/performance'); ?>
<?php require $partial('admin/about'); ?>
	<!-- Pages de niveau supérieur déclarées par les plugins (admin.mounts, section "page") -->
	<!-- ko foreach: adminTabsIn('page') -->
	<div data-bind="visible: $root.tab() === $data.tab" style="display:none">
		<div data-bind="pluginMount: { js: $data.js, plugin: $data.plugin, admin: true }"></div>
	</div>
	<!-- /ko -->
	</div>
</div>
</div>

<?php require $partial('admin/modals'); ?>

<?php require $partial('admin/fields-tpl'); ?>

<?php
$scriptsKo = true;
$scriptsBs = true;
$scriptsModule = 'js/dist/admin.js';
require $partial('_scripts');
?>
</body>
</html>

	<!-- Général / Serveur / Base / Fonctionnalités / Sécurité : formulaires pilotés par le schéma backend -->
	<div data-bind="visible: tab()==='general'" style="display:none">
		<h5><?= $t('common.general') ?></h5>
		<div class="card"><div class="card-body">
			<div class="row">
				<!-- ko template: {name:'fields-tpl', foreach: formSections.general} --><!-- /ko -->
				<div class="col-12 col-xxl-6">
					<div class="row align-items-center mb-2">
						<label class="col-md-4 col-form-label col-form-label-sm">
							<?= $t('admin.favicon') ?>
							<i class="fa-regular fa-circle-question help-icon" tabindex="0"
								data-bind="tooltip: 'admin.favicon_help'"></i>
						</label>
						<div class="col-md-8">
							<div class="d-flex align-items-center gap-2 flex-wrap">
								<img data-bind="attr: { src: faviconUrl }" width="32" height="32" alt="">
								<input id="favicon-input" type="file" class="form-control form-control-sm w-auto"
									accept=".ico,.png,.svg,.jpg,.jpeg,.webp"
									data-bind="event: { change: (d, e) => $root.faviconFile(e.target.files[0] || null) }">
								<button class="btn btn-sm btn-primary"
									data-bind="click: uploadFavicon, enable: faviconFile"><?= $t('admin.favicon_upload') ?></button>
								<button class="btn btn-sm btn-outline-danger" style="display:none"
									data-bind="click: deleteFavicon, visible: favicon() !== ''"><?= $t('admin.favicon_reset') ?></button>
							</div>
						</div>
					</div>
				</div>
			</div>
			<button class="btn btn-primary btn-sm" data-bind="click: () => saveSection('general')"><?= $t('common.save') ?></button>
		</div></div>
	</div>

	<div data-bind="visible: tab()==='database'" style="display:none">
		<h5><?= $t('admin.db_title') ?></h5>
		<div class="card mb-3"><div class="card-body py-2 d-flex align-items-center justify-content-between">
			<div>
				<strong><?= $t('admin.backup_title') ?></strong>
				<div class="text-muted small"><?= $t('admin.backup_help') ?></div>
			</div>
			<a class="btn btn-sm btn-outline-primary text-nowrap" href="api/admin/backup">
				<i class="fa-solid fa-download"></i> <?= $t('admin.backup') ?></a>
		</div></div>
		<div class="card"><div class="card-body">
			<div class="alert alert-info small"><?= $t('admin.db_notice') ?></div>
			<div class="row" data-bind="template: {name:'fields-tpl', foreach: formSections.database}"></div>
			<button class="btn btn-primary btn-sm" data-bind="click: () => saveSection('database')"><?= $t('common.save') ?></button>
			<button class="btn btn-outline-secondary btn-sm" data-bind="click: testDb"><?= $t('admin.test_connection') ?></button>
		</div></div>
	</div>

	<div data-bind="visible: tab()==='features'" style="display:none">
		<h5><?= $t('admin.features') ?></h5>
		<ul class="nav nav-tabs mb-3">
			<li class="nav-item"><a class="nav-link" href="#/features/features"
				data-bind="css:{active: subtabs.features()==='features'}"><?= $t('admin.subtab.features') ?></a></li>
			<li class="nav-item"><a class="nav-link" href="#/features/defaults"
				data-bind="css:{active: subtabs.features()==='defaults'}"><?= $t('admin.subtab.defaults') ?></a></li>
		</ul>
		<div data-bind="visible: subtabs.features()==='features'" style="display:none">
			<div class="card"><div class="card-body">
				<div class="row" data-bind="template: {name:'fields-tpl', foreach: fieldsIn('features','features')}"></div>
				<button class="btn btn-primary btn-sm" data-bind="click: () => saveSection('features')"><?= $t('common.save') ?></button>
			</div></div>
		</div>
		<div data-bind="visible: subtabs.features()==='defaults'" style="display:none">
			<div class="card"><div class="card-body">
				<div class="row" data-bind="template: {name:'fields-tpl', foreach: fieldsIn('features','defaults')}"></div>
				<button class="btn btn-primary btn-sm" data-bind="click: () => saveSection('features')"><?= $t('common.save') ?></button>
			</div></div>
		</div>
	</div>


	<!-- À propos -->
	<div data-bind="visible: tab()==='about'" style="display:none">
		<h5><?= $t('admin.about') ?></h5>
		<div class="card mb-3">
			<div class="card-body">
				<div class="d-flex align-items-center gap-3 flex-wrap">
					<!-- ko with: about -->
					<i class="fa-solid fa-envelope fa-2x text-primary"></i>
					<div class="flex-grow-1">
						<div class="fs-5" data-bind="text: app_name"></div>
						<div class="text-muted small"><?= $t('admin.about.tagline') ?></div>
					</div>
					<span class="badge text-bg-primary fs-6">v<span data-bind="text: version"></span></span>
					<!-- /ko -->
					<!-- ko if: updateInfo() && updateInfo().configured -->
					<button class="btn btn-sm btn-outline-primary" type="button"
						data-bind="click: checkUpdate, disable: !!updateBusy()">
						<i class="fa-solid fa-rotate" data-bind="css:{'fa-spin': updateBusy()==='check'}"></i>
						<?= $t('admin.update.check') ?>
					</button>
					<!-- ko if: updatePending() -->
					<span class="badge text-bg-warning"
						data-bind="attr:{title: $root.t('admin.update.pending', {ver: updateInfo().state.version})}">v<span data-bind="text: updateInfo().state.version"></span></span>
					<!-- /ko -->
					<!-- ko if: !updatePending() && updateResult() -->
					<!-- ko if: updateResult().up_to_date -->
					<span class="badge text-bg-success"><?= $t('admin.update.up_to_date') ?></span>
					<!-- /ko -->
					<!-- ko if: !updateResult().up_to_date -->
					<span class="badge text-bg-primary"
						data-bind="attr:{title: updateResult().name || updateResult().tag}">v<span data-bind="text: updateResult().latest"></span></span>
					<!-- ko if: updateResult().html_url -->
					<a data-bind="attr:{href: updateResult().html_url}" target="_blank" rel="noopener">
						<i class="fa-solid fa-arrow-up-right-from-square"></i></a>
					<!-- /ko -->
					<!-- /ko -->
					<!-- /ko -->
					<!-- ko if: (!updatePending() && updateResult() && !updateResult().up_to_date && updateResult().has_asset) || updateStep()==='downloaded' -->
					<button class="btn btn-sm btn-primary" type="button"
						data-bind="click: downloadUpdate, disable: !!updateBusy()">
						<i class="fa-solid fa-download" data-bind="css:{'fa-spin': updateBusy()==='download'}"></i>
						<span data-bind="text: updateBusy()==='download' ? $root.t('admin.update.downloading') : $root.t('admin.update.download')"></span>
					</button>
					<!-- /ko -->
					<!-- ko if: updateStep()==='extracted' -->
					<button class="btn btn-sm btn-danger" type="button"
						data-bind="click: applyUpdate, disable: !!updateBusy()">
						<i class="fa-solid fa-triangle-exclamation" data-bind="css:{'fa-beat': updateBusy()==='apply'}"></i>
						<span data-bind="text: updateBusy()==='apply' ? $root.t('admin.update.applying') : $root.t('admin.update.apply')"></span>
					</button>
					<!-- /ko -->
					<!-- ko if: updatePending() -->
					<button class="btn btn-sm btn-outline-secondary" type="button"
						data-bind="click: resetUpdate, disable: !!updateBusy()">
						<?= $t('admin.update.reset') ?>
					</button>
					<!-- /ko -->
					<!-- ko if: updateInfo().state && updateInfo().state.migrations_pending -->
					<button class="btn btn-sm btn-warning" type="button"
						data-bind="click: finalizeUpdate, disable: !!updateBusy()">
						<?= $t('admin.update.finalize') ?>
					</button>
					<!-- /ko -->
					<!-- ko if: updateInfo().rollback -->
					<button class="btn btn-sm btn-outline-danger" type="button"
						data-bind="click: rollbackUpdate, disable: !!updateBusy(),
							attr: {title: $root.t('admin.update.rollback_title', {from: updateInfo().rollback.from, to: updateInfo().rollback.to})}">
						<i class="fa-solid fa-rotate-left"></i>
						<?= $t('admin.update.rollback') ?>
					</button>
					<!-- /ko -->
					<!-- /ko -->
					<!-- ko if: updateInfo() && !updateInfo().configured -->
					<span class="text-muted small"><?= $t('admin.update.not_configured') ?></span>
					<!-- /ko -->
					<!-- ko toast: { value: updateErr, variant: 'danger' } --><!-- /ko -->
				</div>
				<!-- ko if: updateInfo() && updateInfo().configured -->
				<!-- ko if: updateInfo().db && updateInfo().db.schema_ahead -->
				<div class="alert alert-danger py-2 mt-2 mb-0 small">
					<i class="fa-solid fa-triangle-exclamation me-1"></i>
					<span data-bind="text: $root.t('admin.update.schema_ahead', {v: updateInfo().db.schema_ahead})"></span>
				</div>
				<!-- /ko -->
				<!-- ko if: updateInfo().state && updateInfo().state.migrations_pending -->
				<div class="alert alert-warning py-2 mt-2 mb-0 small">
					<i class="fa-solid fa-database me-1"></i>
					<span data-bind="text: $root.t('admin.update.migrations_pending')"></span>
				</div>
				<!-- /ko -->
				<!-- /ko -->
			</div>
		</div>

		<!-- ko with: about -->
		<div class="row g-3">
		<div class="col-12 col-xl-6">
		<div class="card h-100"><div class="card-body">
			<h6 class="card-title mb-3"><i class="fa-solid fa-server me-1"></i><?= $t('admin.about.system') ?></h6>
			<table class="table table-sm table-borderless mb-0">
				<tbody>
					<tr><th class="text-muted fw-normal" style="width:40%">PHP</th>
						<td><span data-bind="text: php"></span> <span class="text-muted small">(<span data-bind="text: php_sapi"></span>)</span></td></tr>
					<tr><th class="text-muted fw-normal"><?= $t('admin.about.db_driver') ?></th>
						<td><code data-bind="text: db_driver || '-'"></code></td></tr>
					<tr><th class="text-muted fw-normal">memory_limit</th>
						<td><code data-bind="text: memory_limit"></code></td></tr>
					<tr><th class="text-muted fw-normal">upload_max_filesize</th>
						<td><code data-bind="text: upload_max_filesize"></code></td></tr>
					<tr><th class="text-muted fw-normal">post_max_size</th>
						<td><code data-bind="text: post_max_size"></code></td></tr>
					<tr><th class="text-muted fw-normal"><?= $t('admin.about.db_size') ?></th>
						<td data-bind="text: db_size === null ? $root.t('admin.about.unavailable') : $root.formatSize(db_size)"></td></tr>
					<tr><th class="text-muted fw-normal"><?= $t('admin.about.config_writable') ?></th>
						<td><span class="badge" data-bind="css: config_writable ? 'text-bg-success' : 'text-bg-warning',
							text: $root.t(config_writable ? 'admin.about.writable' : 'admin.about.readonly')"></span></td></tr>
				</tbody>
			</table>
		</div></div>
		</div>
		<div class="col-12 col-xl-6">
		<div class="card h-100"><div class="card-body">
			<h6 class="card-title mb-3"><i class="fa-solid fa-folder-tree me-1"></i><?= $t('admin.about.paths') ?></h6>
			<div class="row mb-1">
				<div class="col-md-3 text-muted small"><?= $t('admin.about.root_dir') ?></div>
				<div class="col"><code class="small text-break" data-bind="text: paths.root"></code></div>
			</div>
			<div class="row mb-1">
				<div class="col-md-3 text-muted small"><?= $t('admin.about.install_dir') ?></div>
				<div class="col"><code class="small text-break" data-bind="text: paths.install"></code></div>
			</div>
			<div class="row">
				<div class="col-md-3 text-muted small"><?= $t('admin.about.storage_dir') ?></div>
				<div class="col"><code class="small text-break" data-bind="text: paths.storage"></code></div>
			</div>
		</div></div>
		</div>
		<div class="col-12 col-xl-6">
		<div class="card h-100"><div class="card-body">
			<h6 class="card-title mb-3"><i class="fa-solid fa-puzzle-piece me-1"></i><?= $t('admin.about.extensions') ?>
				<span class="badge text-bg-warning fw-normal ms-1" style="display:none"
					data-bind="visible: $root.aboutMissingCount() > 0, text: $root.t('admin.about.ext_missing', {count: $root.aboutMissingCount()})"></span>
			</h6>
			<!-- ko foreach: $root.aboutExtensions -->
			<span class="badge fw-normal me-1 mb-1" data-bind="css: ok ? 'text-bg-success' : 'text-bg-secondary'">
				<i class="fa-solid fa-fw" data-bind="css: {'fa-check': ok, 'fa-xmark': !ok}"></i>
				<span data-bind="text: name"></span>
			</span>
			<!-- /ko -->
		</div></div>
		</div>
		<div class="col-12 col-xl-6">
		<div class="card h-100"><div class="card-body">
			<h6 class="card-title mb-3"><i class="fa-solid fa-hard-drive me-1"></i><?= $t('admin.about.storage_usage') ?></h6>
			<div class="text-muted small" data-bind="visible: $root.aboutLoading()">
				<span class="spinner-border spinner-border-sm me-1" role="status"></span><?= $t('common.loading') ?>
			</div>
			<table class="table table-sm table-borderless mb-0" data-bind="visible: !$root.aboutLoading()">
				<thead><tr><th class="text-muted fw-normal"><?= $t('admin.about.dir') ?></th>
					<th class="text-muted fw-normal text-end"><?= $t('admin.about.size') ?></th></tr></thead>
				<tbody data-bind="foreach: storage">
					<tr><td><code data-bind="text: name"></code></td>
						<td class="text-end" data-bind="text: $root.formatSize(bytes)"></td></tr>
				</tbody>
			</table>
		</div></div>
		</div>
		</div>
		<!-- /ko -->
	</div>


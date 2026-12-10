	<!-- Extensions -->
	<div data-bind="visible: tab()==='plugins'" style="display:none">
		<div class="d-flex justify-content-between align-items-center mb-2">
			<h5 class="mb-0"><?= $t('admin.plugins') ?></h5>
			<button class="btn btn-sm btn-icon btn-outline-secondary" type="button"
				data-bind="click: function(){ refreshPlugins(); checkPluginsCatalog(true) }, disable: catalogBusy, tooltip: 'common.refresh'">
				<i class="fa-solid fa-rotate" data-bind="css:{'fa-spin': catalogBusy}"></i>
			</button>
		</div>
		<!-- ko toast: { value: pluginsErr, variant: 'danger' } --><!-- /ko -->
		<table class="table table-hover table-sm align-middle">
			<thead class="table-light"><tr><th><?= $t('common.name') ?></th><th>Version</th><th><?= $t('admin.enabled') ?></th><th><?= $t('admin.plugin_user_allowed') ?></th><th></th></tr></thead>
			<tbody>
				<!-- ko foreach: plugins -->
				<tr>
					<td>
						<span data-bind="text: $root.pluginLabel($data)"></span>
						<code class="text-muted small ms-1" data-bind="text: name, visible: $root.pluginLabel($data) !== name"></code>
						<div class="text-muted small" data-bind="text: $root.t(description)"></div>
					</td>
					<td>
						<span data-bind="text: version"></span>
						<!-- ko if: $root.catalogFor(name)?.compatible === false -->
						<span class="badge text-bg-warning ms-1" data-bind="text: $root.t('admin.plugins.incompatible')"></span>
						<!-- /ko -->
					</td>
					<td>
						<div class="form-check form-switch">
							<input class="form-check-input" type="checkbox" data-bind="checked: enabled, event: { change: $parent.togglePlugin }">
						</div>
					</td>
					<td>
						<!-- ko ifnot: admin_only -->
						<div class="form-check form-switch">
							<input class="form-check-input" type="checkbox"
								data-bind="checked: user_allowed, event: { change: $parent.togglePluginAllowed }, enable: enabled()">
						</div>
						<!-- /ko -->
						<!-- ko if: admin_only --><span class="text-muted">-</span><!-- /ko -->
					</td>
					<td class="text-end text-nowrap">
						<!-- ko if: $root.catalogFor(name)?.update_available -->
						<button class="btn btn-sm btn-icon btn-outline-primary"
							data-bind="click: $parent.updatePlugin, disable: $parent.pluginBusy() === name, tooltip: 'admin.plugins.update'">
							<i class="fa-solid fa-download"></i>
						</button>
						<!-- /ko -->
						<button class="btn btn-sm btn-icon btn-outline-secondary" data-bind="click: $parent.editPluginConfig, enable: has_schema, tooltip: 'admin.configure'">
							<i class="fa-solid fa-gear"></i>
						</button>
						<button class="btn btn-sm btn-icon btn-outline-danger"
							data-bind="click: $parent.removePlugin, disable: $parent.pluginBusy() === name, tooltip: 'admin.plugins.remove'">
							<i class="fa-solid fa-trash-can"></i>
						</button>
					</td>
				</tr>
				<!-- /ko -->
				<!-- Catalogue GitHub (PluginPackageService) : entrées non installées -->
				<!-- ko foreach: catalogAvailable -->
				<tr>
					<td>
						<span data-bind="text: $root.pluginLabel($data)"></span>
						<code class="text-muted small ms-1" data-bind="text: name, visible: $root.pluginLabel($data) !== name"></code>
						<div class="text-muted small" data-bind="text: $root.t(description)"></div>
					</td>
					<td>
						<span class="badge text-bg-secondary" data-bind="text: 'v' + latest"></span>
						<!-- ko if: compatible === false -->
						<span class="badge text-bg-warning ms-1" data-bind="text: $root.t('admin.plugins.incompatible')"></span>
						<!-- /ko -->
					</td>
					<td></td>
					<td></td>
					<td class="text-end">
						<button class="btn btn-sm btn-primary" type="button"
							data-bind="click: $root.installPlugin, disable: $root.pluginBusy() === name || compatible === false">
							<i class="fa-solid fa-download"></i>
							<span data-bind="text: $root.pluginBusy() === name ? $root.t('admin.plugins.installing') : $root.t('admin.plugins.install')"></span>
						</button>
					</td>
				</tr>
				<!-- /ko -->
			</tbody>
		</table>
		<div class="text-muted small" data-bind="visible: plugins().length === 0 && catalogAvailable().length === 0 && !catalogBusy()" style="display:none">
			<?= $t('admin.no_plugins') ?>
		</div>
		<!-- ko if: pluginCatalog() && pluginCatalog().configured === false -->
		<div class="text-muted small"><?= $t('admin.plugins.not_configured') ?></div>
		<!-- /ko -->
	</div>


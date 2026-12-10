	<!-- Templates -->
	<div data-bind="visible: tab()==='themes'" style="display:none">
		<h5><?= $t('admin.themes') ?></h5>
		<table class="table table-hover table-sm align-middle">
			<thead class="table-light"><tr><th><?= $t('common.name') ?></th><th><?= $t('common.label') ?></th><th>Version</th><th><?= $t('admin.default_theme') ?></th><th><?= $t('admin.theme_user_allowed') ?></th><th></th></tr></thead>
			<tbody data-bind="foreach: themes">
				<tr>
					<td>
						<span data-bind="text: name"></span>
						<div class="text-muted small" data-bind="visible: $data.extends, text: $root.t('admin.theme_inherits', {name: $data.extends})"></div>
					</td>
					<td data-bind="text: $root.t(label)"></td>
					<td data-bind="text: version"></td>
					<td>
						<button class="btn btn-sm btn-icon btn-link p-0 border-0"
							data-bind="click: $root.setThemeDefault, enable: name !== $root.themeDefault(), tooltip: 'admin.theme_set_default'">
							<i data-bind="css: name === $root.themeDefault() ? 'fa-solid fa-star text-warning' : 'fa-regular fa-star text-muted'"></i>
						</button>
					</td>
					<td>
						<div class="form-check form-switch">
							<input class="form-check-input" type="checkbox"
								data-bind="checked: allowed, event: {change: $parent.toggleThemeAllowed}, enable: name !== $root.themeDefault()">
						</div>
					</td>
					<td class="text-end">
						<button class="btn btn-sm btn-icon btn-outline-secondary" data-bind="click: $parent.editThemeConfig, tooltip: 'admin.configure'">
							<i class="fa-solid fa-gear"></i>
						</button>
					</td>
				</tr>
			</tbody>
		</table>

	</div>


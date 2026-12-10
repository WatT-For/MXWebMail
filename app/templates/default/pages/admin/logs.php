	<!-- Logs -->
	<div data-bind="visible: tab()==='logs'" style="display:none">
		<h5><?= $t('admin.logs') ?></h5>
		<ul class="nav nav-tabs mb-3">
			<li class="nav-item"><a class="nav-link" href="#/logs/viewer"
				data-bind="css:{active: subtabs.logs()==='viewer'}"><?= $t('admin.subtab.viewer') ?></a></li>
			<li class="nav-item"><a class="nav-link" href="#/logs/params"
				data-bind="css:{active: subtabs.logs()==='params'}"><?= $t('admin.subtab.params') ?></a></li>
		</ul>
		<div data-bind="visible: subtabs.logs()==='viewer'" style="display:none">
			<div class="d-flex align-items-center gap-2 mb-2">
				<select class="form-select form-select-sm" style="width:auto" data-bind="value: logFile">
					<option value="app"><?= $t('admin.log_app') ?></option>
					<option value="mail"><?= $t('admin.log_mail') ?></option>
					<option value="auth"><?= $t('admin.log_auth') ?></option>
				</select>
				<button class="btn btn-sm btn-icon btn-outline-secondary" type="button"
					data-bind="click: loadLogs, tooltip: 'common.refresh'">
					<i class="fa-solid fa-rotate"></i>
				</button>
				<button class="btn btn-sm btn-icon btn-outline-danger" type="button"
					data-bind="click: clearLog, tooltip: 'admin.log_clear'">
					<i class="fa-solid fa-eraser"></i>
				</button>
			</div>
			<pre class="bg-dark text-light p-3 rounded small" style="max-height:60vh;overflow:auto" data-bind="text: logs().join('\n')"></pre>
		</div>
		<div data-bind="visible: subtabs.logs()==='params'" style="display:none">
			<div class="card"><div class="card-body">
				<div class="row" data-bind="template: {name:'fields-tpl', foreach: formSections.logs}"></div>
				<button class="btn btn-primary btn-sm" data-bind="click: () => saveSection('logs')"><?= $t('common.save') ?></button>
			</div></div>
		</div>
	</div>


	<!-- Domaines -->
	<div data-bind="visible: tab()==='domains'" style="display:none">
		<div class="d-flex justify-content-between mb-2">
			<h5><?= $t('admin.domains') ?></h5>
			<button class="btn btn-sm btn-primary" data-bind="click: newDomain, visible: subtabs.domains()==='list'"><i class="fa-solid fa-plus"></i> <?= $t('common.add') ?></button>
		</div>
		<ul class="nav nav-tabs mb-3">
			<li class="nav-item"><a class="nav-link" href="#/domains/list"
				data-bind="css:{active: subtabs.domains()==='list'}"><?= $t('admin.domains') ?></a></li>
			<li class="nav-item"><a class="nav-link" href="#/domains/params"
				data-bind="css:{active: subtabs.domains()==='params'}"><?= $t('admin.subtab.params') ?></a></li>
		</ul>
		<div data-bind="visible: subtabs.domains()==='list'" style="display:none">
			<table class="table table-hover table-sm align-middle">
				<thead class="table-light"><tr><th><?= $t('common.name') ?></th><th>IMAP</th><th>SMTP</th><th><?= $t('admin.status') ?></th><th></th></tr></thead>
				<tbody data-bind="foreach: domains">
					<tr>
						<td>
							<span data-bind="text: name"></span>
							<span class="badge text-bg-info" data-bind="visible: name === '*'"><?= $t('admin.domain_wildcard') ?></span>
							<span class="badge text-bg-secondary" data-bind="visible: detected"><?= $t('admin.domain_auto') ?></span>
						</td>
						<td><span data-bind="text: imap_host"></span>:<span data-bind="text: imap_port"></span> <span class="badge text-bg-secondary" data-bind="text: imap_encryption"></span></td>
						<td><span data-bind="text: smtp_host"></span>:<span data-bind="text: smtp_port"></span> <span class="badge text-bg-secondary" data-bind="text: smtp_encryption"></span></td>
						<td>
							<i class="fa-solid" data-bind="css: Number(active) ? 'fa-check text-success' : 'fa-xmark text-danger'"></i>
							<i class="fa-solid fa-user-tag text-warning ms-1" tabindex="0" style="display:none"
								data-bind="visible: secondary_only, tooltip: 'admin.secondary_only'"></i>
						</td>
						<td class="text-end">
							<button class="btn btn-sm btn-icon btn-outline-secondary" data-bind="click: $parent.editDomain"><i class="fa-solid fa-pen"></i></button>
							<button class="btn btn-sm btn-icon btn-outline-danger" data-bind="click: $parent.deleteDomain"><i class="fa-solid fa-trash"></i></button>
						</td>
					</tr>
				</tbody>
			</table>
		</div>
		<div data-bind="visible: subtabs.domains()==='params'" style="display:none">
			<div class="card"><div class="card-body">
				<h6 class="mb-2"><?= $t('admin.resolution') ?></h6>
				<div class="row" data-bind="template: {name:'fields-tpl', foreach: fieldsIn('domains','')}"></div>
				<button class="btn btn-primary btn-sm" data-bind="click: () => saveSection('domains')"><?= $t('common.save') ?></button>
			</div></div>
		</div>
	</div>


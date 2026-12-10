		<!-- Filtres Sieve -->
		<div data-bind="visible: tab()==='filters'" style="display:none">
			<div class="alert alert-info" data-bind="visible: $root.features().sieve === false" style="display:none"><?= $t('settings.sieve_unavailable') ?></div>
			<!-- ko toast: { value: filtersError, variant: 'warning' } --><!-- /ko -->
			<div data-bind="visible: $root.features().sieve !== false" style="display:none">
				<ul class="nav nav-tabs mb-3">
					<li class="nav-item"><a class="nav-link" href="#/@settings/filters/list"
						data-bind="css:{active: filtersTab()==='list'}"><?= $t('settings.filters') ?></a></li>
					<li class="nav-item"><a class="nav-link" href="#/@settings/filters/vacation"
						data-bind="css:{active: filtersTab()==='vacation'}"><?= $t('settings.vacation') ?></a></li>
				</ul>
				<div data-bind="visible: filtersTab()==='list'" style="display:none">
					<div class="d-flex justify-content-end mb-2">
						<div class="btn-group btn-group-sm">
							<button class="btn btn-primary" data-bind="click: () => newFilter('empty')">
								<i class="fa-solid fa-plus"></i> <?= $t('common.add') ?></button>
							<button class="btn btn-primary dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false">
								<span class="visually-hidden"><?= $t('settings.filters.templates') ?></span>
							</button>
							<ul class="dropdown-menu dropdown-menu-end" data-bind="foreach: filterTemplates">
								<li><a class="dropdown-item" href="#" data-bind="click: () => $parent.newFilter(value), text: $root.t(key)"></a></li>
							</ul>
						</div>
					</div>
					<table class="table table-hover table-sm align-middle">
						<thead class="table-light"><tr>
							<th><?= $t('common.name') ?></th><th><?= $t('settings.status') ?></th><th></th>
						</tr></thead>
						<tbody data-bind="foreach: filters">
							<tr>
								<td data-bind="text: name"></td>
								<td><span class="badge text-bg-success" data-bind="visible: active" style="display:none"><?= $t('settings.active') ?></span></td>
								<td class="text-end text-nowrap">
									<button class="btn btn-sm btn-icon btn-outline-success" data-bind="click: $parent.activateFilter, visible: !active" style="display:none">
										<i class="fa-solid fa-circle-play" data-bind="tooltip: 'settings.activate'"></i></button>
									<button class="btn btn-sm btn-icon btn-outline-warning" data-bind="click: $parent.deactivateFilter, visible: active" style="display:none">
										<i class="fa-solid fa-circle-stop" data-bind="tooltip: 'settings.deactivate'"></i></button>
									<button class="btn btn-sm btn-icon btn-outline-secondary" data-bind="click: $parent.editFilter"><i class="fa-solid fa-pen"></i></button>
									<button class="btn btn-sm btn-icon btn-outline-danger" data-bind="click: $parent.deleteFilter, visible: !active" style="display:none"><i class="fa-solid fa-trash"></i></button>
									<!-- ko if: active -->
									<span class="d-inline-block" tabindex="0" data-bind="tooltip: 'settings.filters.delete_active_hint'">
										<button class="btn btn-sm btn-icon btn-outline-danger" disabled><i class="fa-solid fa-trash"></i></button>
									</span>
									<!-- /ko -->
								</td>
							</tr>
						</tbody>
					</table>
				</div>
				<div data-bind="visible: filtersTab()==='vacation'" style="display:none">
					<div class="card mb-3" data-bind="visible: vacation" style="display:none">
						<div class="card-body" data-bind="with: vacation">
							<div class="alert alert-warning py-1 small" style="display:none"
								data-bind="visible: !$parent.vacationManaged()"><?= $t('settings.vacation_unmanaged') ?></div>
							<div class="form-check mb-2">
								<input class="form-check-input" type="checkbox" id="vac-on" data-bind="checked: enabled">
								<label class="form-check-label" for="vac-on"><?= $t('settings.vacation_enabled') ?></label>
							</div>
							<div class="row g-2 mb-2">
								<div class="col-6 col-md-3"><label class="form-label small"><?= $t('settings.vacation_from') ?></label>
									<input type="date" class="form-control form-control-sm" data-bind="value: from"></div>
								<div class="col-6 col-md-3"><label class="form-label small"><?= $t('settings.vacation_to') ?></label>
									<input type="date" class="form-control form-control-sm" data-bind="value: to"></div>
								<div class="col-6 col-md-2"><label class="form-label small"><?= $t('settings.vacation_days') ?></label>
									<input type="number" min="1" max="30" class="form-control form-control-sm" data-bind="value: days"></div>
								<div class="col-6 col-md-4"><label class="form-label small"><?= $t('settings.vacation_subject') ?></label>
									<input type="text" class="form-control form-control-sm" data-bind="value: subject"></div>
							</div>
							<div class="mb-2"><label class="form-label small"><?= $t('settings.vacation_message') ?></label>
								<textarea class="form-control form-control-sm" rows="4" data-bind="value: message"></textarea></div>
							<div class="mb-2">
								<label class="form-label small"><?= $t('settings.vacation_addresses') ?>
									<i class="fa-regular fa-circle-question help-icon" tabindex="0"
										data-bind="tooltip: 'settings.vacation_addresses_help'"></i></label>
								<div class="dropdown">
									<button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button"
										data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false"
										data-bind="text: $root.t('settings.vacation_n_addresses', { n: addresses().length })"></button>
									<ul class="dropdown-menu" data-bind="foreach: $parent.vacationAddressChoices">
										<li><label class="dropdown-item d-flex align-items-center gap-2">
											<input class="form-check-input m-0" type="checkbox"
												data-bind="checkedValue: $data, checked: $parent.addresses">
											<span data-bind="text: $data"></span>
										</label></li>
									</ul>
								</div>
							</div>
							<button class="btn btn-primary btn-sm" data-bind="click: $parent.saveVacation, enable: $parent.vacationManaged"><?= $t('common.save') ?></button>
						</div>
					</div>
				</div>
			</div>
		</div>


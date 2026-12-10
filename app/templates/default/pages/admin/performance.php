	<!-- Performance : compression HTTP + caches -->
	<div data-bind="visible: tab()==='performance'" style="display:none">
		<h5><?= $t('admin.performance') ?></h5>
		<ul class="nav nav-tabs mb-3">
			<li class="nav-item"><a class="nav-link" href="#/performance/http"
				data-bind="css:{active: subtabs.performance()==='http'}"><?= $t('admin.subtab.http') ?></a></li>
			<li class="nav-item"><a class="nav-link" href="#/performance/cache"
				data-bind="css:{active: subtabs.performance()==='cache'}"><?= $t('admin.subtab.cache') ?></a></li>
		</ul>
		<div data-bind="visible: subtabs.performance()==='http'" style="display:none">
			<div class="card"><div class="card-body">
				<div class="row" data-bind="template: {name:'fields-tpl', foreach: fieldsIn('performance','http')}"></div>
				<button class="btn btn-primary btn-sm" data-bind="click: () => saveSection('performance')"><?= $t('common.save') ?></button>
			</div></div>
		</div>
		<div data-bind="visible: subtabs.performance()==='cache'" style="display:none">
			<div class="card"><div class="card-body">
				<div class="row" data-bind="template: {name:'fields-tpl', foreach: fieldsIn('performance','cache')}"></div>
				<button class="btn btn-primary btn-sm" data-bind="click: () => saveSection('performance')"><?= $t('common.save') ?></button>
			</div></div>
		</div>
	</div>


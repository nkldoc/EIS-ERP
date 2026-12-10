(function () {
    Ext.openAdminOverviewSearch = function () {
        var resultType = 'pr';
        var typeLabels = {pr: 'PR', contract: 'สัญญา', ir: 'IR', ap: 'AP', d: 'เลขเบิก D'};
        var historyKey = 'supplies.adminOverviewSearch.history.' + String((Ext.session || {}).user_id || 0);
        var history = [];
        try {
            var saved = Ext.decode(window.localStorage.getItem(historyKey) || '[]');
            if (Object.prototype.toString.call(saved) === '[object Array]') Ext.each(saved, function (item) {
                if (history.length < 10 && item && Object.prototype.hasOwnProperty.call(typeLabels, item.type) &&
                    typeof item.keyword === 'string' && item.keyword.replace(/\s/g, '')) {
                    history.push({type: item.type, keyword: item.keyword});
                }
            });
        } catch (ignore) {}
        var historyStore = new Ext.data.JsonStore({fields: ['type', 'keyword', 'type_label'], data: []});
        function refreshHistory() {
            var rows = [];
            Ext.each(history, function (item) { rows.push({type: item.type, keyword: item.keyword, type_label: typeLabels[item.type]}); });
            historyStore.loadData(rows);
        }
        function rememberSearch(searchType, value) {
            var recent = [{type: searchType, keyword: value}];
            Ext.each(history, function (item) {
                if (recent.length < 10 && !(item.type === searchType && item.keyword.toLowerCase() === value.toLowerCase())) recent.push(item);
            });
            history = recent;
            try { window.localStorage.setItem(historyKey, Ext.encode(history)); } catch (ignore) {}
            refreshHistory();
            keyword.lastQuery = null;
        }
        refreshHistory();
        var type = new Ext.form.ComboBox({width: 150, mode: 'local', triggerAction: 'all', editable: false,
            store: [['pr', 'PR'], ['contract', 'สัญญา'], ['ir', 'IR'], ['ap', 'AP'], ['d', 'เลขเบิก D']], value: 'pr'});
        var keyword = new Ext.form.ComboBox({width: 320, emptyText: 'ระบุเลขเอกสารทั้งหมดหรือบางส่วน', enableKeyEvents: true,
            store: historyStore, mode: 'local', triggerAction: 'all', editable: true, forceSelection: false,
            displayField: 'keyword', valueField: 'keyword', minChars: 0, queryDelay: 100, typeAhead: false,
            tpl: '<tpl for="."><div class="x-combo-list-item"><span style="color:#64748b">{type_label:htmlEncode}</span> — {keyword:htmlEncode}</div></tpl>',
            listeners: {
                specialkey: function (field, event) { if (event.getKey() === event.ENTER && !field.isExpanded()) search(); },
                select: function (field, record) { type.setValue(record.get('type')); field.collapse(); }
            }});
        var store = new Ext.data.JsonStore({url: 'tor/api/adminOverviewSearch.php', method: 'GET', root: 'data',
            fields: ['sp_tor_id', 'sp_tor_contract_id', 'sp_check_period_hdr_id', 'c_code', 'c_name', 'pr_code', 'contract_code', 'i_enabled']});
        function search() {
            var requestedKeyword = String(keyword.getRawValue() || '').replace(/^\s+|\s+$/g, '');
            if (!requestedKeyword) { keyword.focus(); return; }
            var requestedType = type.getValue();
            keyword.collapse();
            rememberSearch(requestedType, requestedKeyword);
            store.load({params: {type: requestedType, keyword: requestedKeyword}, callback: function (records, options, success) {
                if (success) resultType = requestedType;
                if (!success) Ext.Msg.alert('แจ้งเตือน', 'ค้นหาไม่สำเร็จ กรุณาลองอีกครั้ง');
                else if (!records.length) Ext.Msg.alert('ผลการค้นหา', 'ไม่พบเอกสารที่ค้นหา');
            }});
        }
        function openDetails() {
            var record = grid.getSelectionModel().getSelected();
            if (!record) return Ext.Msg.alert('แจ้งเตือน', 'กรุณาเลือกเอกสาร');
            var checkId = Number(record.get('sp_check_period_hdr_id'));
            // Retired inspections remain searchable without requesting an active-only inspection filter.
            Ext.showContractDetails(record, {allowAdminEdit: true,
                sp_tor_id: resultType === 'pr' ? Number(record.get('sp_tor_id')) : 0,
                sp_check_period_hdr_id: Number(record.get('i_enabled')) === 1 ? checkId : 0,
                initialTab: checkId ? 3 : (resultType === 'contract' ? 2 : 0), maximized: true});
        }
        var grid = new Ext.grid.GridPanel({store: store, border: false, loadMask: true,
            sm: new Ext.grid.RowSelectionModel({singleSelect: true}),
            columns: [{header: 'เลขเอกสาร', dataIndex: 'c_code', width: 210, renderer: Ext.util.Format.htmlEncode},
                {header: 'เลข PR', dataIndex: 'pr_code', width: 180, renderer: Ext.util.Format.htmlEncode},
                {header: 'เลขสัญญา', dataIndex: 'contract_code', width: 210, renderer: Ext.util.Format.htmlEncode},
                {header: 'เรื่อง / โครงการ', dataIndex: 'c_name', width: 500, renderer: Ext.util.Format.htmlEncode}],
            listeners: {rowdblclick: openDetails},
            tbar: ['ค้นหาจาก', type, keyword, {icon: '../images/icons/ui-search-history.svg', tooltip: 'ประวัติการค้นหาล่าสุด 10 รายการ', handler: function () {
                if (!history.length) return Ext.Msg.alert('ประวัติการค้นหา', 'ยังไม่มีประวัติการค้นหา');
                keyword.lastQuery = null; keyword.doQuery('', true); keyword.focus();
            }}, {text: 'ค้นหา', iconCls: 'icon-magnifier', handler: search}, '-', {text: 'เปิดรายละเอียด', iconCls: 'icon-application-view-list', handler: openDetails}]});
        new Ext.Viewport({layout: 'fit', items: [grid]});
        keyword.focus(false, 200);
    };
})();

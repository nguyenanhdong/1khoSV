/* 1Kho CMS – Việc của kho (Kho vận, giao diện điện thoại): mỗi việc một thẻ, một nút xác nhận lớn.
 * Kho không nhập số liệu: hàng / số lượng lấy theo đơn Kinh doanh đã duyệt. Không có giá (server đã lọc). */
(function ($, AM) {
    'use strict';

    var cfg = window.AM_WH || {};
    var orders = cfg.orders || [], carriers = cfg.carriers || [];
    var TYPES = AM.data.orderTypes || {};

    var TABS = [
        { key: 'export', label: '📤 Cần xuất', hint: 'Kinh doanh đã duyệt đơn — lấy hàng theo danh sách rồi bấm "Đã xuất kho".',
          test: function (o) { return o.status === 'confirmed'; } },
        { key: 'ship', label: '🚛 Chờ gửi xe', hint: 'Hàng đã xuất — mang ra nhà xe, chụp ảnh (nếu cần) rồi bấm "Đã gửi nhà xe".',
          test: function (o) { return o.status === 'exported' && o.type !== 'assembly'; } },
        { key: 'shipping', label: '🚚 Đang giao', hint: 'Khi khách báo đã nhận hàng, bấm "Khách đã nhận".',
          test: function (o) { return o.status === 'shipping'; } },
        { key: 'stock', label: '📦 Nhập thành phẩm', hint: 'Lắp ráp đã xong — đưa máy vào kho rồi bấm "Đã nhập kho".',
          test: function (o) { return o.status === 'assembled'; } },
        { key: 'done', label: '✓ Đã xong', hint: 'Việc đã hoàn thành trong 3 ngày gần nhất.',
          test: function (o) { return o.status === 'delivered'; } }
    ];
    var state = { tab: null };

    function tabOf(key) { return TABS.filter(function (t) { return t.key === key; })[0]; }
    function listOf(tab) { return orders.filter(tab.test); }

    function applyOrder(data) {
        var o = data && data.order;
        if (!o) return;
        var keep = ['confirmed', 'exported', 'shipping', 'assembled', 'delivered'].indexOf(o.status) >= 0 && !(o.status === 'exported' && o.type === 'assembly');
        orders = orders.filter(function (x) { return x.id !== o.id; });
        if (keep) orders.unshift(o);
        render();
    }

    /** Linh kiện cần xuất cho đơn lắp ráp / bảo hành: theo danh sách Kinh doanh đã khai báo, chưa có thì theo định mức */
    function partsToIssue(o) {
        if (o.parts && o.parts.length) return o.parts.map(function (p) { return { part: p.id, name: p.name, unit: p.unit, qty: p.qtyTotal }; });
        if (o.type === 'assembly') return (o.autoParts || []).map(function (p) { return { part: p.part, name: p.name, unit: p.unit, qty: p.qty, stock: p.stock }; });
        return [];
    }

    function itemsHtml(o) {
        var rows;
        if (o.type === 'warranty' || (o.type === 'assembly' && o.status === 'confirmed')) {
            rows = partsToIssue(o).map(function (p) {
                var short = p.stock !== undefined && p.stock < p.qty;
                return '<li><span>🔩 ' + AM.esc(p.name) + '</span><b>× ' + p.qty + ' ' + AM.esc(p.unit || '') + '</b>' +
                    (short ? '<em>⚠ tồn ' + p.stock + '</em>' : '') + '</li>';
            });
            if (o.type === 'assembly') {
                rows.unshift('<li class="am-wh-sub">Linh kiện cho: ' + o.items.map(function (i) { return AM.esc(i.name) + ' × ' + i.qty; }).join(', ') + '</li>');
            }
        } else {
            rows = o.items.map(function (i) {
                return '<li><span>' + (i.kind === 'part' ? '🔩 ' : '🚜 ') + AM.esc(i.name) + '</span><b>× ' + i.qty + ' ' + AM.esc(i.unit || '') + '</b></li>';
            });
        }
        return rows.length ? '<ul class="am-wh-items">' + rows.join('') + '</ul>' : '<div class="am-wh-warn">⚠ Đơn chưa có danh sách linh kiện — báo Kinh doanh bổ sung</div>';
    }

    function actionOf(o) {
        switch (o.status) {
            case 'confirmed': return ['export', o.type === 'new' ? '📤 Đã xuất kho' : '📤 Đã xuất linh kiện', '#2563eb'];
            case 'exported': return o.type === 'assembly' ? null : ['ship', '🚛 Đã gửi nhà xe', '#f97316'];
            case 'shipping': return ['receive', '✓ Khách đã nhận', '#059669'];
            case 'assembled': return ['stock', '📦 Đã nhập kho', '#059669'];
        }
        return null;
    }

    function cardHtml(o) {
        var t = TYPES[o.type] || {}, act = actionOf(o), phone = (o.customerPhone || '').replace(/[^\d+]/g, '');
        var when = o.status === 'delivered' ? (o.type === 'assembly' ? o.stockedAt : o.deliveredAt) : (o.approvedAt || o.orderedAt);
        return '<div class="am-wh-card" data-id="' + o.id + '">' +
            '<div class="am-wh-card-top">' + AM.badge(t.short || o.type, t.color || '#6b7280', t.bg || '#f1f5f9') +
            '<b class="am-wh-code">' + o.id + '</b><span class="am-wh-time">' + AM.esc(when || '') + '</span></div>' +
            (o.type !== 'assembly' ? '<div class="am-wh-cust"><div class="am-wh-name">' + AM.esc(AM.orderCustomer(o)) + '</div>' +
                (phone ? '<a class="am-wh-call" href="tel:' + AM.esc(phone) + '">📞 ' + AM.esc(o.customerPhone) + '</a>' : '') +
                (o.customerAddress ? '<div class="am-wh-addr">📍 ' + AM.esc(o.customerAddress) + '</div>' : '') + '</div>' : '') +
            itemsHtml(o) +
            (o.note ? '<div class="am-wh-note">📝 ' + AM.esc(o.note) + '</div>' : '') +
            (o.carrier ? '<div class="am-wh-note">🚛 ' + AM.esc(o.carrier) + (o.carrierPhone ? ' · <a href="tel:' + AM.esc(o.carrierPhone) + '">' + AM.esc(o.carrierPhone) + '</a>' : '') +
                (o.shippedAt ? ' · gửi ' + AM.esc(o.shippedAt) : '') + '</div>' : '') +
            (o.sale ? '<div class="am-wh-meta">👔 KD: ' + AM.esc(o.sale) + (o.invoiceNo ? ' · HĐ ' + AM.esc(o.invoiceNo) : '') + '</div>' : '') +
            (act ? '<button type="button" class="am-wh-btn" data-wh-action="' + act[0] + '" style="background:' + act[2] + '">' + act[1] + '</button>'
                : o.status === 'delivered' ? '<div class="am-wh-done">✓ ' + AM.esc(o.statusLabel || 'Hoàn thành') + '</div>' : '') +
            '</div>';
    }

    function render() {
        if (!state.tab) {
            var first = TABS.filter(function (t) { return t.key !== 'done' && listOf(t).length; })[0];
            state.tab = (first || TABS[0]).key;
        }
        $('#am-wh-tabs').html(TABS.map(function (t) {
            var n = listOf(t).length;
            return '<button type="button" class="am-wh-tab' + (t.key === state.tab ? ' active' : '') + '" data-wh-tab="' + t.key + '">' + t.label +
                (n && t.key !== 'done' ? ' <span>' + n + '</span>' : '') + '</button>';
        }).join(''));
        var tab = tabOf(state.tab), list = listOf(tab);
        $('#am-wh-hint').text(tab.hint);
        $('#am-wh-list').html(list.length ? list.map(cardHtml).join('')
            : '<div class="am-wh-empty"><div>🎉</div>Không có việc nào ở mục này</div>');
    }

    function find(id) { return orders.filter(function (o) { return o.id === id; })[0]; }

    function doExport(o) {
        var parts = o.type === 'new' ? [] : partsToIssue(o);
        if (o.type !== 'new' && !parts.length) {
            AM.toast('⚠ Đơn chưa có danh sách linh kiện — báo Kinh doanh bổ sung', false);
            return;
        }
        var list = o.type === 'new'
            ? o.items.map(function (i) { return AM.esc(i.name) + ' × ' + i.qty + ' ' + AM.esc(i.unit || ''); })
            : parts.map(function (p) { return AM.esc(p.name) + ' × ' + p.qty + ' ' + AM.esc(p.unit || ''); });
        AM.confirm({
            title: '📤 Xác nhận đã xuất — ' + o.id,
            message: 'Đã lấy đủ hàng ra khỏi kho:<ul style="margin:8px 0 0 18px">' + list.map(function (x) { return '<li>' + x + '</li>'; }).join('') + '</ul>' + AM.onBehalfNote(),
            okLabel: 'Đã xuất kho', okColor: '#2563eb',
            onOk: function () {
                AM.api('order.export', { id: o.id, exportDate: AM.isoToday(), parts: o.type === 'assembly' ? parts.map(function (p) { return { part: p.part, qty: p.qty }; }) : [] })
                    .done(applyOrder);
            }
        });
    }

    var HANDLERS = {
        export: doExport,
        ship: function (o) { AM.shipForm(o, carriers, applyOrder); },
        receive: function (o) { AM.receiveForm(o, applyOrder); },
        stock: function (o) {
            AM.confirm({
                title: '📦 Nhập kho thành phẩm — ' + o.id,
                message: 'Đã đưa vào kho: ' + o.items.map(function (i) { return '<b>' + AM.esc(i.name) + ' × ' + i.qty + '</b>'; }).join(', ') + '.' + AM.onBehalfNote(),
                okLabel: 'Đã nhập kho', okColor: '#059669',
                onOk: function () { AM.api('order.stock', { id: o.id }).done(applyOrder); }
            });
        }
    };

    $(function () {
        if (!$('#am-wh-list').length) return;
        var focus = AM.query('tab');
        if (focus && tabOf(focus)) state.tab = focus;
        render();
        $('#am-wh-tabs').on('click', '[data-wh-tab]', function () { state.tab = $(this).data('wh-tab'); render(); });
        $('#am-wh-list').on('click', '[data-wh-action]', function () {
            var o = find($(this).closest('[data-id]').data('id')), h = HANDLERS[$(this).data('wh-action')];
            if (o && h) h(o);
        });
        $('[data-action="wh-refresh"]').on('click', function () {
            var url = new URL(window.location.href);
            url.searchParams.set('tab', state.tab);
            window.location.href = url.toString();
        });
    });
})(jQuery, window.AM);

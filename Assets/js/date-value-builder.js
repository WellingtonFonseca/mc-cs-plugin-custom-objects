/*
 * Copy of mautic-patches-bundle-5 Resources/js/date-value-builder.js (0.21.0): keep in sync.
 * The date value builder of the campaign condition "<object> field value": the user picks Data fixa / Relativo / Período / Aniversário instead of typing "-20 weeks".
 * The stored text is what core's segment engine understands (core matches the relative keywords by exact text, in the
 * language of the server), so both screens store the same strings. The keywords by internal key come from the server
 * (setRelative). Pure decisions (parse, valueOf) are tested in Node; the DOM part is checked in the browser.
 */
(function (root) {
    'use strict';

    var MODES = [['fixed', 'Data fixa'], ['relative', 'Relativo'], ['period', 'Período'], ['birthday', 'Aniversário']];
    var PERIODS = [['today', 'hoje'], ['tomorrow', 'amanhã'], ['yesterday', 'ontem'], ['week_this', 'esta semana'], ['week_next', 'próxima semana'], ['week_last', 'semana anterior'],
        ['month_this', 'este mês'], ['month_next', 'próximo mês'], ['month_last', 'mês anterior'], ['year_this', 'este ano'], ['year_next', 'próximo ano'], ['year_last', 'ano anterior']];
    var UNITS = [['day', 'dias'], ['week', 'semanas'], ['month', 'meses'], ['year', 'anos']];
    var NUMBER_ERROR = 'Informe um número inteiro maior ou igual a 1.';

    // core's relative keywords by internal key, in the user's language (installed from the server: core matches the stored text exactly)
    var RELATIVE = {};

    function setRelative(map) { RELATIVE = map || {}; }

    /** The text core's segment filter understands for a period key ("esta semana" in pt_BR; english when the server sent none). */
    function periodText(key) {
        if (RELATIVE[key]) { return RELATIVE[key]; }
        var m = /^(week|month|year)_(this|next|last)$/.exec(key);

        return m ? m[2] + ' ' + m[1] : key;
    }

    function periodKey(value) {
        var low = value.toLowerCase();
        var found = null;
        PERIODS.forEach(function (p) {
            if (p[0] === low || p[1] === low || (RELATIVE[p[0]] || '').toLowerCase() === low) { found = p[0]; }
        });
        // the english words core's list uses ("this week", "last month", ...)
        var en = /^(this|next|last) (week|month|year)$/.exec(low);

        return found || (en ? en[2] + '_' + en[1] : null);
    }

    /** The stored value as the builder's state; null when the value is none of the four kinds (it is then left untouched). */
    function parseDate(value) {
        var v = (value || '').trim();
        var m;
        if (v === '' || /^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/.test(v)) { return {mode: 'fixed'}; }
        var key = periodKey(v);
        if (key) { return {mode: 'period', key: key}; }
        if ((m = /^([+-])\s*(\d+)\s*(day|week|month|year)s?$/i.exec(v))) { return {mode: 'relative', dir: m[1], num: m[2], unit: m[3].toLowerCase()}; }
        if (v.toLowerCase() === (RELATIVE.anniversary || '').toLowerCase()) { return {mode: 'birthday', slack: false, num: ''}; }
        if ((m = /^\+\s*(\d+)\s*days?\s+(?:birthday|anniversary)$/i.exec(v)) || (m = /^(?:birthday|anniversary)(?:\s*\+\s*(\d+)\s*days?)?$/i.exec(v))) { return {mode: 'birthday', slack: m[1] !== undefined, num: m[1] || ''}; }

        return null;
    }

    function positiveIntOf(text) {
        var v = String(text == null ? '' : text).trim();

        return /^\d+$/.test(v) && parseInt(v, 10) >= 1 ? parseInt(v, 10) : null;
    }

    /**
     * The stored text of a builder state {mode, dir, num, unit, period, slack, slackNum} (the inputs as text):
     * {value} or {error, field: 'num' | 'slack'}; mode "fixed" has no value of its own (core's input is the picker).
     */
    function valueOf(st) {
        if (st.mode === 'relative') {
            var n = positiveIntOf(st.num);
            if (n === null) { return {error: NUMBER_ERROR, field: 'num'}; }

            return {value: st.dir + n + ' ' + st.unit + (n === 1 ? '' : 's')};
        }
        if (st.mode === 'period') { return {value: periodText(st.period)}; }
        if (st.mode === 'birthday') {
            if (!st.slack) { return {value: RELATIVE.anniversary || 'anniversary'}; }
            var b = positiveIntOf(st.slackNum);
            if (b === null) { return {error: NUMBER_ERROR, field: 'slack'}; }

            // leading "+": core's datetime save keeps such a text as is (anything else is parsed as a date); DateAnniversary strips the word and applies the rest
            return {value: '+' + b + ' day' + (b === 1 ? '' : 's') + ' anniversary'};
        }

        return {};
    }

    function options($, list, selected) {
        return list.map(function (o) { return $('<option></option>').val(o[0]).text(o[1]).prop('selected', o[0] === selected); });
    }

    /** What the inputs of the builder say: {value, error, field (the invalid input)}. */
    function build($, st) {
        var $w = st.$wrap;
        var $nums = $w.find('.co-date__num');
        var slack = $w.find('.co-date__slack').val() === '1';
        if (st.mode === 'birthday') { $nums.last().prop('disabled', !slack); }
        var out = valueOf({
            mode: st.mode, dir: $w.find('.co-date__dir').val(), num: $nums.first().val(), unit: $w.find('.co-date__unit').val(),
            period: $w.find('.co-date__period').val(), slack: slack, slackNum: $nums.last().val()
        });
        if (out.field) { out.field = out.field === 'num' ? $nums.first() : $nums.last(); }

        return out;
    }

    function wrap($, parsed) {
        var $wrap = $('<div class="co-date"></div>');
        var $fixed = $('<div class="co-date__pane" data-mode="fixed"></div>');
        var $rel = $('<div class="co-date__pane" data-mode="relative"></div>')
            .append($('<select class="form-control not-chosen co-date__dir" aria-label="Direção"></select>').append(options($, [['-', 'antes de hoje'], ['+', 'depois de hoje']], parsed.dir || '-')))
            .append($('<input type="number" min="1" step="1" class="form-control co-date__num" aria-label="Quantidade">').val(parsed.mode === 'relative' ? parsed.num : '1'))
            .append($('<select class="form-control not-chosen co-date__unit" aria-label="Unidade"></select>').append(options($, UNITS, parsed.unit || 'day')));
        var $per = $('<div class="co-date__pane" data-mode="period"></div>')
            .append($('<select class="form-control not-chosen co-date__period" aria-label="Período"></select>').append(options($, PERIODS, parsed.key || 'today')));
        var $bd = $('<div class="co-date__pane" data-mode="birthday"></div>')
            .append($('<select class="form-control not-chosen co-date__slack" aria-label="Folga"></select>').append(options($, [['0', 'sem folga'], ['1', 'com folga']], parsed.slack ? '1' : '0')))
            .append($('<input type="number" min="1" step="1" class="form-control co-date__num" aria-label="Dias de folga">').val(parsed.slack ? parsed.num : '7').prop('disabled', !parsed.slack))
            .append('<span class="co-date__unit-text">dias</span>');

        return $wrap.append($fixed, $rel, $per, $bd);
    }

    /** The select "Tipo" (Data fixa / Relativo / Período / Aniversário). */
    function typeBox($, mode) {
        return $('<span class="co-date__typebox"></span>')
            .append($('<select class="form-control not-chosen co-date__type" aria-label="Tipo"></select>').append(options($, MODES, mode)));
    }

    var api = {
        MODES: MODES, PERIODS: PERIODS, UNITS: UNITS, NUMBER_ERROR: NUMBER_ERROR, setRelative: setRelative, periodText: periodText,
        periodKey: periodKey, parseDate: parseDate, valueOf: valueOf, build: build, wrap: wrap, typeBox: typeBox
    };

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = api;
    } else {
        root.CustomObjectsDateValue = api;
    }
})(typeof window !== 'undefined' ? window : this);

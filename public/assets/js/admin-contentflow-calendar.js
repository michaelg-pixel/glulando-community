/**
 * glulando SPA — ContentFlow Kalender v1.0
 * Monats-Kalender mit Content-Planung pro Tag + Plattform-Indikatoren
 * REGEL: < 300 Zeilen!
 */

window.ContentFlowCalendar = {
    currentMonth: new Date().getMonth(),
    currentYear: new Date().getFullYear(),
    items: [],

    async render(container, onEdit, onNew) {
        this._onEdit = onEdit;
        this._onNew = onNew;
        this._container = container;
        await this.loadMonth();
        this.draw();
    },

    async loadMonth() {
        const start = `${this.currentYear}-${String(this.currentMonth + 1).padStart(2, '0')}-01`;
        const endDate = new Date(this.currentYear, this.currentMonth + 1, 0);
        const end = `${this.currentYear}-${String(this.currentMonth + 1).padStart(2, '0')}-${endDate.getDate()}`;
        const data = await API.get(`/content-calendar?limit=100`);
        this.items = (data?.items || []).filter(i => {
            const d = i.scheduled_at || i.created_at;
            return d && d >= start && d <= end + 'T23:59:59';
        });
    },

    draw() {
        const c = this._container;
        const months = ['Januar','Februar','März','April','Mai','Juni','Juli','August','September','Oktober','November','Dezember'];
        const days = ['Mo','Di','Mi','Do','Fr','Sa','So'];
        const firstDay = new Date(this.currentYear, this.currentMonth, 1);
        const lastDay = new Date(this.currentYear, this.currentMonth + 1, 0);
        let startWeekday = firstDay.getDay() - 1;
        if (startWeekday < 0) startWeekday = 6;

        c.innerHTML = `
        <div class="flex justify-between items-center mb-3">
            <button class="btn btn-ghost btn-sm" id="acf-cal-prev">◀</button>
            <h3 style="margin:0;font-size:16px;">${months[this.currentMonth]} ${this.currentYear}</h3>
            <button class="btn btn-ghost btn-sm" id="acf-cal-next">▶</button>
        </div>
        <div id="acf-cal-grid" style="display:grid;grid-template-columns:repeat(7,1fr);gap:2px;"></div>`;

        const grid = document.getElementById('acf-cal-grid');
        const today = new Date();
        const todayStr = `${today.getFullYear()}-${String(today.getMonth()+1).padStart(2,'0')}-${String(today.getDate()).padStart(2,'0')}`;

        // Header
        days.forEach(d => {
            grid.insertAdjacentHTML('beforeend', `<div style="text-align:center;font-size:11px;font-weight:600;color:var(--text-muted);padding:4px 0;">${d}</div>`);
        });

        // Leere Zellen vor dem 1.
        for (let i = 0; i < startWeekday; i++) {
            grid.insertAdjacentHTML('beforeend', `<div style="min-height:60px;"></div>`);
        }

        // Tage
        for (let day = 1; day <= lastDay.getDate(); day++) {
            const dateStr = `${this.currentYear}-${String(this.currentMonth+1).padStart(2,'0')}-${String(day).padStart(2,'0')}`;
            const dayItems = this.items.filter(i => (i.scheduled_at || i.created_at || '').startsWith(dateStr));
            const isToday = dateStr === todayStr;

            const dots = dayItems.slice(0, 3).map(i => {
                const col = this.platformColor(i.platform);
                const st = this.statusIcon(i.status);
                return `<div class="acf-cal-dot" data-id="${i.id}" title="${H.esc(i.title)}" style="font-size:10px;line-height:1.2;padding:1px 3px;border-radius:3px;background:${col};color:#fff;cursor:pointer;overflow:hidden;white-space:nowrap;text-overflow:ellipsis;max-width:100%;">${st}${H.esc(H.truncate(i.title,14))}</div>`;
            }).join('');
            const more = dayItems.length > 3 ? `<div style="font-size:9px;color:var(--text-muted);">+${dayItems.length - 3} mehr</div>` : '';

            grid.insertAdjacentHTML('beforeend', `
            <div class="acf-cal-day" data-date="${dateStr}" style="min-height:60px;border:1px solid var(--border);border-radius:6px;padding:3px;cursor:pointer;${isToday ? 'background:var(--primary-light,rgba(37,99,235,0.08));border-color:var(--primary);' : ''}">
                <div style="font-size:11px;font-weight:${isToday ? '700' : '400'};color:${isToday ? 'var(--primary)' : 'var(--text)'};margin-bottom:2px;">${day}</div>
                <div style="display:flex;flex-direction:column;gap:1px;">${dots}${more}</div>
            </div>`);
        }

        // Events
        document.getElementById('acf-cal-prev').addEventListener('click', () => this.navigate(-1));
        document.getElementById('acf-cal-next').addEventListener('click', () => this.navigate(1));

        grid.querySelectorAll('.acf-cal-dot').forEach(d => {
            d.addEventListener('click', (e) => { e.stopPropagation(); this._onEdit(d.dataset.id); });
        });
        grid.querySelectorAll('.acf-cal-day').forEach(d => {
            d.addEventListener('click', () => this._onNew(d.dataset.date));
        });
    },

    async navigate(offset) {
        this.currentMonth += offset;
        if (this.currentMonth > 11) { this.currentMonth = 0; this.currentYear++; }
        if (this.currentMonth < 0) { this.currentMonth = 11; this.currentYear--; }
        await this.loadMonth();
        this.draw();
    },

    platformColor(p) {
        return {
            instagram: '#E1306C', facebook: '#1877F2', linkedin: '#0A66C2',
            tiktok: '#000000', youtube: '#FF0000', twitter: '#1DA1F2',
            blog: '#10B981', email: '#F59E0B'
        }[p] || '#6B7280';
    },

    statusIcon(s) {
        return { idea: '💡', draft: '📝', scheduled: '📅', published: '✅' }[s] || '';
    }
};

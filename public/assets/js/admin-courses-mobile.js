    return '<div style="border-left:4px solid ' + statusColor + ';background:#fff;border-radius:12px;margin-bottom:12px;box-shadow:0 1px 3px rgba(0,0,0,.08);overflow:hidden">'
    + '<div style="padding:14px 16px">'
    + '<div style="display:flex;align-items:center;gap:12px;margin-bottom:10px">'
    + thumb
    + '<div style="min-width:0;flex:1">'
    + '<div class="font-semibold" style="font-size:15px;line-height:1.3;margin-bottom:4px">' + H.esc(c.title) + '</div>'
    + (c.description ? '<div style="font-size:12px;color:#888;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' + H.esc(c.description).substring(0,50) + '</div>' : '')
    + '</div></div>'
    + '<div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px">'
    + '<span class="badge badge-' + (c.status === 'published' ? 'success' : 'neutral') + '">' + (c.status === 'published' ? 'Live' : 'Entwurf') + '</span>'
    + '<span class="badge" style="background:' + accessBadge[0] + '15;color:' + accessBadge[0] + ';border:1px solid ' + accessBadge[0] + '30">' + accessBadge[1] + '</span>'
    + '<span class="badge badge-neutral">' + (c.video_count || 0) + ' Videos</span>'
    + (c.category ? '<span class="badge badge-neutral">' + H.esc(c.category) + '</span>' : '')
    + '</div>'
    + '<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">'
    + '<button class="btn btn-primary btn-sm edit-course" data-id="' + c.id + '" style="font-size:13px;padding:8px 0;border-radius:8px;width:100%">✏️ Bearbeiten</button>'
    + '<a href="/courses/' + c.id + '" target="_blank" class="btn btn-ghost btn-sm" style="font-size:13px;padding:8px 0;border-radius:8px;width:100%;text-align:center;border:1px solid #e5e7eb">👁 Vorschau</a>'
    + '<button class="btn btn-ghost btn-sm toggle-course" data-id="' + c.id + '" data-status="' + c.status + '" style="font-size:13px;padding:8px 0;border-radius:8px;width:100%;border:1px solid #e5e7eb">' + (c.status === 'published' ? '⏸ Deaktivieren' : '▶ Aktivieren') + '</button>'
    + coverBtn
    + '<button class="btn btn-sm del-course" data-id="' + c.id + '" style="font-size:13px;padding:8px 0;border-radius:8px;width:100%;grid-column:span 2;background:#FEE2E2;color:#DC2626;border:1px solid #FECACA">🗑 Löschen</button>'
    + '</div>'
    + '</div></div>';
}
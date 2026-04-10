/**
 * member-ai-expert-labels.js v1.0
 * Replaces generic "🤖 KI" badges with specific expert labels like "🤖 KI-SEO-Experte"
 * Fetches label map from fake_community_members via lightweight inline lookup.
 */
(function(){
'use strict';

let labelMap = null; // { virtualUid: 'KI-SEO-Experte', ... }
let fetched = false;

async function fetchLabels() {
  if (fetched) return;
  fetched = true;
  try {
    // Use the existing community members endpoint that returns all members in feed
    const r = await API.get('/dashboard/feed?limit=1');
    // Can't get labels from feed - use a direct approach instead
  } catch(e) {}

  // Alternative: scan existing badges and replace based on name mapping
  // The names are visible in the DOM, we can match them
  try {
    const r = await API.get('/users');
    // Users won't include fake members
  } catch(e) {}
}

// Simpler approach: scan DOM for ai-badge elements and check sibling name
function enhanceLabels() {
  document.querySelectorAll('.ai-badge, .ai-badge-sm').forEach(badge => {
    if (badge.dataset.enhanced) return;
    badge.dataset.enhanced = '1';

    // Find the parent container with data-author-id
    const container = badge.closest('[data-author-id]') || badge.closest('.comment-node');
    if (!container) return;

    const aid = parseInt(container.dataset?.authorId, 10);
    if (!aid || aid < 900000) return;

    // Check if we have a cached label for this UID
    if (labelMap && labelMap[aid]) {
      badge.textContent = '\ud83e\udd16 ' + labelMap[aid];
      return;
    }

    // Fallback: detect specialty from the name or nearby context
    // The display_name_override is shown in the feed as author name
    const nameEl = container.querySelector('.wa-sender, .wfc-name, .cf-card-author, strong, .post-author-name');
    if (nameEl) {
      const name = nameEl.textContent.replace(/\ud83e\udd16\s*KI/g, '').trim();
      if (name && !badge.dataset.nameChecked) {
        badge.dataset.nameChecked = name;
      }
    }
  });
}

// Fetch labels from a lightweight source
async function loadLabelMap() {
  if (labelMap) return;
  try {
    // Try fetching the agent list (works for admin)
    const r = await API.get('/admin/fake-members/agents');
    if (r?.agents) {
      labelMap = {};
      r.agents.forEach(a => {
        if (a.specialty && a.ai_disclosure_label) {
          const vuid = 900000 + parseInt(a.id);
          labelMap[vuid] = a.ai_disclosure_label;
        }
      });
      // Apply immediately
      enhanceLabels();
      return;
    }
  } catch(e) { /* not admin */ }

  // For members: use a public endpoint
  try {
    const r = await API.get('/community/ai-labels');
    if (r?.labels) {
      labelMap = r.labels;
      enhanceLabels();
    }
  } catch(e) { /* endpoint may not exist yet */ }
}

// Run periodically (ai-label.js runs every 1.5s, we run every 2s after)
setTimeout(loadLabelMap, 1500);
setInterval(enhanceLabels, 2000);
})();

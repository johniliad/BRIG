import { beforeEach, describe, expect, it, vi } from 'vitest';
import { clearDraft, DRAFT_STORAGE_KEY, loadDraft, saveDraft } from '../src/services/draft';
import { DEFAULT_PROFILE, emptyObservation } from '../src/data/demo';
import type { NarrativeEditState } from '../src/types';

const storage = new Map<string, string>();

beforeEach(() => {
  storage.clear();
  vi.stubGlobal('localStorage', {
    getItem: (key: string) => storage.get(key) ?? null,
    setItem: (key: string, value: string) => void storage.set(key, value),
    removeItem: (key: string) => void storage.delete(key),
  });
});

function narrativeEdit(): NarrativeEditState {
  return {
    base: 'deterministic-base',
    narrative: {
      headline: 'Edited headline',
      executiveMessage: 'Edited executive message',
      positiveDevelopments: ['Positive edit'],
      keyRisks: ['Risk edit'],
      priorities: ['Priority edit'],
      boardActions: [{
        category: 'request_management_action',
        title: 'Edited action',
        rationale: 'Edited rationale',
        priority: 'primary',
        relatedMetrics: ['patch_sla_compliance'],
      }],
      managementNote: 'Edited note',
      sections: [],
    },
  };
}

describe('draft persistence', () => {
  it('persists manual narrative edits with the draft', () => {
    const observation = emptyObservation('patch_sla_compliance');
    saveDraft({
      profile: DEFAULT_PROFILE,
      selectedKeys: [observation.metric_key],
      observations: { [observation.metric_key]: observation },
      privacyMode: 'deterministic',
      demoActive: false,
      narrativeEdit: narrativeEdit(),
    });

    const restored = loadDraft();
    expect(restored?.narrativeEdit?.base).toBe('deterministic-base');
    expect(restored?.narrativeEdit?.narrative.headline).toBe('Edited headline');
    expect(restored?.narrativeEdit?.narrative.boardActions[0]?.rationale).toBe('Edited rationale');
  });

  it('drops malformed narrative edits instead of breaking report rendering', () => {
    storage.set(DRAFT_STORAGE_KEY, JSON.stringify({
      profile: DEFAULT_PROFILE,
      selectedKeys: [],
      observations: {},
      privacyMode: 'deterministic',
      demoActive: false,
      narrativeEdit: { base: 'x', narrative: { headline: 12 } },
    }));

    expect(loadDraft()?.narrativeEdit).toBeNull();
  });

  it('clears current and legacy draft keys', () => {
    storage.set(DRAFT_STORAGE_KEY, '{}');
    storage.set('brig_draft_v2', '{}');
    clearDraft();
    expect(storage.has(DRAFT_STORAGE_KEY)).toBe(false);
    expect(storage.has('brig_draft_v2')).toBe(false);
  });
});

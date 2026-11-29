import type { BoardAction, BoardProfile, MetricObservation, NarrativeEditState, NarrativeModel, PrivacyMode } from '../types';
import { emptyObservation } from '../data/demo';
import { METRICS } from '../data/library';

export const DRAFT_STORAGE_KEY = 'brig_draft_v3';
export const DRAFT_SCHEMA_VERSION = 3;

export interface StoredDraft {
  schemaVersion: number;
  savedAt: string;
  profile: BoardProfile;
  selectedKeys: string[];
  observations: Record<string, MetricObservation>;
  privacyMode: PrivacyMode;
  demoActive: boolean;
  narrativeEdit?: NarrativeEditState | null;
}

function stringList(value: unknown): string[] {
  return Array.isArray(value) ? value.filter((item): item is string => typeof item === 'string') : [];
}

const BOARD_ACTION_CATEGORIES = new Set<BoardAction['category']>(['maintain_course', 'redirect_investment', 'accelerate_remediation', 'increase_assurance', 'reduce_exposure', 'investigate_data_quality', 'review_risk_appetite', 'request_management_action', 'monitor']);
const KNOWN_METRIC_KEYS = new Set(METRICS.map((metric) => metric.metric_key));

function sanitiseBoardActions(value: unknown): BoardAction[] {
  if (!Array.isArray(value)) return [];
  return value.flatMap((item) => {
    if (!item || typeof item !== 'object') return [];
    const action = item as Partial<BoardAction>;
    if (typeof action.title !== 'string' || !action.title.trim()) return [];
    return [{
      category: BOARD_ACTION_CATEGORIES.has(action.category as BoardAction['category']) ? action.category as BoardAction['category'] : 'request_management_action',
      title: action.title,
      rationale: typeof action.rationale === 'string' ? action.rationale : '',
      priority: action.priority === 'primary' ? 'primary' : 'supporting',
      relatedMetrics: stringList(action.relatedMetrics).filter((key) => KNOWN_METRIC_KEYS.has(key)),
    }];
  });
}

function sanitiseNarrativeEdit(value: unknown): NarrativeEditState | null {
  if (!value || typeof value !== 'object') return null;
  const edit = value as Partial<NarrativeEditState>;
  const narrative = edit.narrative as Partial<NarrativeModel> | undefined;
  if (typeof edit.base !== 'string' || !narrative || typeof narrative !== 'object') return null;
  if (typeof narrative.headline !== 'string' || typeof narrative.executiveMessage !== 'string') return null;
  return {
    base: edit.base,
    narrative: {
      headline: narrative.headline,
      executiveMessage: narrative.executiveMessage,
      positiveDevelopments: stringList(narrative.positiveDevelopments),
      keyRisks: stringList(narrative.keyRisks),
      priorities: stringList(narrative.priorities),
      boardActions: sanitiseBoardActions(narrative.boardActions),
      managementNote: typeof narrative.managementNote === 'string' ? narrative.managementNote : '',
      sections: Array.isArray(narrative.sections)
        ? narrative.sections.flatMap((section) => {
            if (!section || typeof section !== 'object') return [];
            const candidate = section as Partial<NarrativeModel['sections'][number]>;
            return typeof candidate.key === 'string' && typeof candidate.heading === 'string' && typeof candidate.body === 'string'
              ? [{ key: candidate.key, heading: candidate.heading, body: candidate.body }]
              : [];
          })
        : [],
    },
  };
}

export function loadDraft(): StoredDraft | null {
  try {
    const raw = localStorage.getItem(DRAFT_STORAGE_KEY) ?? localStorage.getItem('brig_draft_v2');
    if (!raw) return null;
    const draft = JSON.parse(raw) as Partial<StoredDraft>;
    if (
      !draft.profile ||
      !Array.isArray(draft.selectedKeys) ||
      !draft.observations ||
      typeof draft.observations !== 'object'
    ) {
      return null;
    }
    const validKeys = new Set(METRICS.map((metric) => metric.metric_key));
    const selectedKeys = [...new Set(draft.selectedKeys.filter((key): key is string => typeof key === 'string' && validKeys.has(key)))];
    const observations: Record<string, MetricObservation> = {};
    for (const key of selectedKeys) {
      const rawObservation = (draft.observations as Record<string, Partial<MetricObservation>>)[key] ?? {};
      const fallback = emptyObservation(key);
      const dataStatus = rawObservation.dataStatus ?? (rawObservation.applicable === false ? 'not_applicable' : rawObservation.current !== null && rawObservation.current !== undefined ? 'available' : 'not_set');
      observations[key] = {
        ...fallback,
        ...rawObservation,
        metric_key: key,
        dataStatus,
        applicable: dataStatus !== 'not_applicable',
        history: Array.isArray(rawObservation.history) ? rawObservation.history.filter((value): value is number => Number.isFinite(value)) : [],
        lowerThreshold: Number.isFinite(rawObservation.lowerThreshold) ? rawObservation.lowerThreshold as number : null,
        upperThreshold: Number.isFinite(rawObservation.upperThreshold) ? rawObservation.upperThreshold as number : null,
        comparisonMissingReason: typeof rawObservation.comparisonMissingReason === 'string' ? rawObservation.comparisonMissingReason : '',
      };
    }
    return {
      ...(draft as StoredDraft),
      schemaVersion: DRAFT_SCHEMA_VERSION,
      selectedKeys,
      observations,
      narrativeEdit: sanitiseNarrativeEdit(draft.narrativeEdit),
    };
  } catch {
    return null;
  }
}

export function saveDraft(draft: Omit<StoredDraft, 'schemaVersion' | 'savedAt'>): string | null {
  try {
    const savedAt = new Date().toISOString();
    localStorage.setItem(
      DRAFT_STORAGE_KEY,
      JSON.stringify({ ...draft, schemaVersion: DRAFT_SCHEMA_VERSION, savedAt } satisfies StoredDraft),
    );
    return savedAt;
  } catch {
    return null;
  }
}

export function clearDraft(): void {
  try {
    localStorage.removeItem(DRAFT_STORAGE_KEY);
    localStorage.removeItem('brig_draft_v2');
  } catch {
    /* storage is optional */
  }
}
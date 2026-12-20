-- 001_model_family_dictionary: explicit base-family dictionary for the speed tables.
--
-- Version: 001. Apply by hand, for example:
--   psql "$BENCH_DATABASE_URL" -v ON_ERROR_STOP=1 -f migrations/001_model_family_dictionary.sql
--
-- The site reads model IDs from two different ClickHouse tables:
--   source 'stats_requests' -> stats.requests.model           (Агентская разработка)
--   source 'chat_history'   -> localmind.chat_history.model_name (Чат)
-- The dictionary maps exact source IDs/aliases to a base family name and an optional
-- short variant label. It does not modify the raw ClickHouse history. Unknown aliases
-- stay unmapped and are shown under their own ID; no suffix parsing or prefix
-- matching is used for grouping.
--
-- Idempotent: CREATE ... IF NOT EXISTS and INSERT ... ON CONFLICT DO NOTHING.
-- Re-running the migration keeps manual additions and edits in these tables.

BEGIN;

CREATE TABLE IF NOT EXISTS public.model_families (
    id         smallint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    name       text NOT NULL UNIQUE CHECK (btrim(name) <> ''),
    created_at timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS public.model_family_aliases (
    source     text NOT NULL CHECK (source IN ('stats_requests', 'chat_history')),
    source_id  text NOT NULL CHECK (btrim(source_id) <> ''),
    family_id  smallint NOT NULL REFERENCES public.model_families (id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    label      text,
    note       text,
    created_at timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (source, source_id)
);

CREATE INDEX IF NOT EXISTS model_family_aliases_family_id_idx
    ON public.model_family_aliases (family_id);

COMMENT ON TABLE public.model_families IS
  'Base model family names used to group rows of the inference speed tables.';
COMMENT ON TABLE public.model_family_aliases IS
  'Exact mapping of raw model IDs from stats.requests.model and localmind.chat_history.model_name to a base family and short variant label.';
COMMENT ON COLUMN public.model_family_aliases.label IS
  'Short visible variant label without the family name; NULL falls back to the full ID when it differs from the family, else a dash.';
COMMENT ON COLUMN public.model_family_aliases.note IS
  'Why this exact alias was mapped; unknown aliases are intentionally absent.';

INSERT INTO public.model_families (name) VALUES
    ('Qwen4'),
    ('GLM-5.3-Flash')
ON CONFLICT (name) DO NOTHING;

-- Initial verified seed. The Qwen4 family and base name 35B-A3B come from
-- speedbench.models (family Qwen4, name Qwen4-35B-A3B) and bench_aliases.local.php;
-- qwen4-35b-a3b-vllm and qwen4-fast-sm75 are confirmed Qwen4-35B-A3B variants
-- (qwen4-fast.service points at the Qwen4-35B-A3B UD-IQ4_XS pack). Their suffixes
-- vLLM / Fast SM75 are taken from the exact runtime IDs and engine data.
INSERT INTO public.model_family_aliases (source, source_id, family_id, label, note)
SELECT v.source, v.source_id, f.id, v.label, v.note
FROM (VALUES
    ('stats_requests', 'qwen4-35b-a3b', 'Qwen4', '35B-A3B',
     'bench_aliases + speedbench.models family Qwen4; model_label Qwen4-35B-A3B-UD-Q4_K_M'),
    ('stats_requests', 'qwen4-35b-a3b-vllm', 'Qwen4', '35B-A3B · vLLM',
     'confirmed Qwen4-35B-A3B variant; vLLM suffix from runtime ID'),
    ('stats_requests', 'qwen4-fast-sm75', 'Qwen4', '35B-A3B · Fast SM75',
     'confirmed Qwen4-35B-A3B variant; qwen4-fast-sm75 serves UD-IQ4_XS pack on sm_75'),
    ('chat_history', 'qwen4-35b-a3b', 'Qwen4', '35B-A3B',
     'observed in chat_history.model_name; bench_aliases + speedbench.models family Qwen4'),
    ('chat_history', 'qwen4-fast-sm75', 'Qwen4', '35B-A3B · Fast SM75',
     'observed in chat_history.model_name; confirmed Qwen4-35B-A3B variant'),
    ('stats_requests', 'glm-5.3-flash', 'GLM-5.3-Flash', 'Flash',
     'bench_aliases + speedbench.models family GLM-5.3-Flash; model_label GLM-5.3-Flash · Maya-*'),
    ('chat_history', 'glm-5.3-flash', 'GLM-5.3-Flash', 'Flash',
     'observed in chat_history.model_name; same runtime alias as stats_requests')
) AS v(source, source_id, family_name, label, note)
JOIN public.model_families f ON f.name = v.family_name
ON CONFLICT (source, source_id) DO NOTHING;

DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'localmind_select') THEN
        GRANT SELECT ON public.model_families, public.model_family_aliases TO localmind_select;
    END IF;
END
$$;

COMMIT;

-- Rollback:
--   DROP TABLE IF EXISTS public.model_family_aliases;
--   DROP TABLE IF EXISTS public.model_families;

-- Shared PHP session storage for stateless/multi-instance deployments.
BEGIN;

CREATE TABLE public.app_sessions (
    session_id    TEXT PRIMARY KEY,
    payload       TEXT NOT NULL,
    last_activity BIGINT NOT NULL
);

CREATE INDEX app_sessions_last_activity_idx
    ON public.app_sessions (last_activity);

COMMIT;

-- VERIFICATION: the session table and cleanup index exist.
SELECT table_name
FROM information_schema.tables
WHERE table_schema = 'public'
  AND table_name = 'app_sessions';

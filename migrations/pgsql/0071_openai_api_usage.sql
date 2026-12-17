-- Safe budget admission for real OpenAI Responses requests. Never store prompt or response content.
CREATE TABLE ai_api_usage (
    id char(32) PRIMARY KEY CHECK (id ~ '^[0-9a-f]{32}$'),
    month date NOT NULL,
    model varchar(80) NOT NULL,
    status varchar(16) NOT NULL DEFAULT 'reserved'
        CHECK (status IN ('reserved','completed','rejected','uncertain')),
    charged_nano_usd bigint NOT NULL CHECK (charged_nano_usd >= 0),
    input_tokens integer NOT NULL DEFAULT 0 CHECK (input_tokens >= 0),
    output_tokens integer NOT NULL DEFAULT 0 CHECK (output_tokens >= 0),
    provider_request_id varchar(128) NOT NULL DEFAULT '',
    created_at timestamptz NOT NULL DEFAULT clock_timestamp(),
    completed_at timestamptz,
    CONSTRAINT ai_api_usage_month_start CHECK (EXTRACT(DAY FROM month) = 1)
);
CREATE INDEX ai_api_usage_month_idx ON ai_api_usage(month);

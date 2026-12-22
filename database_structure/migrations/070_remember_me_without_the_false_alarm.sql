-- ============================================================
--  Remember-me, without the false alarm
-- ------------------------------------------------------------
--  auth_try_remember() rotates the token on every use and treats
--  a known selector carrying a stale validator as theft: it
--  deletes every remember token the user holds, writes an
--  auth.remember_token_reuse line to the audit log, and sends
--  them back to the password prompt.
--
--  That is the right response to a copied cookie. The trouble is
--  that it is also what a single honest browser looks like.
--
--  Two requests leaving the same browser at the same moment both
--  carry the cookie as it was. The first rotates it; the second
--  arrives a few milliseconds later holding what is now the old
--  validator. Measured, not guessed: two simultaneous requests
--  with one cookie produced one 200 and one 302 to the login
--  page, one auth.login_remembered and one
--  auth.remember_token_reuse, and left the user with zero tokens
--  — signed out of every device they own, with a security alert
--  in the log naming them as the thief.
--
--  Two tabs restored when a browser starts is exactly the moment
--  a remember cookie is used, so this is not a corner.
--
--  So the row remembers the validator it just replaced, and for a
--  short while either one is accepted. A second request from the
--  same browser presents the previous validator within
--  milliseconds and is let through. A copy used an hour or a day
--  later presents it long after the window has shut, and is still
--  burned — which is the case the detector was written for.
-- ============================================================

ALTER TABLE remember_tokens
    ADD COLUMN IF NOT EXISTS previous_validator_hash VARCHAR(64),
    ADD COLUMN IF NOT EXISTS rotated_at              TIMESTAMPTZ;

COMMENT ON COLUMN remember_tokens.previous_validator_hash IS
    'The validator this row held before the last rotation. Accepted '
    'alongside the current one for a few seconds after rotated_at, so '
    'that concurrent requests from one browser are not mistaken for a '
    'stolen cookie.';

COMMENT ON COLUMN remember_tokens.rotated_at IS
    'When validator_hash was last replaced. Bounds how long '
    'previous_validator_hash stays acceptable.';

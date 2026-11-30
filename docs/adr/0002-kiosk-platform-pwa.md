# ADR-0002: Kiosk platform is a tablet PWA

- **Status:** Accepted
- **Date:** 2026-11-23
- **Decision ID:** D-10 (TKRestOS Master Prompt, section 36)
- **Decided by:** Product owner

## Context

Self-order kiosks can run as a tablet PWA in the browser, or as a device locked to one app by the OS (for example Windows Assigned Access or Android kiosk mode). The plan (section 1.1) makes the PWA the default platform for the waiter app, staff tools and the customer menu.

## Decision

The kiosk is a tablet PWA: the same web app, opened full-screen, served from the same origin as the rest of Forkiva. It is not a device-locked native app.

## Consequences

- Kiosk mode is built on the existing PWA and the existing customer ordering API. No separate app.
- Devices are locked down by configuration (full-screen, no navigation controls, idle reset), not by the OS.
- The kiosk is behind a feature flag and a settings-driven list of payment options (plan, Phase 1).
- Payment options that need a provider (card, UPI) depend on D-22, the payment provider. Until D-22 is decided, the kiosk offers only options that need no provider.
- The fire gate (FIRE-001) applies to kiosk orders the same way it applies to every other channel.
- Offline operation is out of scope for the kiosk (plan D-12).

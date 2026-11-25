# Domain modules

The backend is organized as a Laravel modular monolith. Domain modules will
own their application logic and expose explicit contracts to other modules;
cross-module workflows should use those contracts or domain events.

This directory is intentionally a scaffold only. Module implementations and
domain migrations are held until the database, security, and API designs are
reconciled and approved. Do not put tenant authorization in controllers or
trust a client-supplied tenant identifier.

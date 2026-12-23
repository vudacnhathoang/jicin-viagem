CREATE TABLE municipalities (
    code INTEGER PRIMARY KEY,
    name TEXT NOT NULL
);

CREATE TABLE cadastral_territories(
    code INTEGER PRIMARY KEY,
    name TEXT NOT NULL,
    municipality_code INTEGER NOT NULL REFERENCES municipalities(code)
);

CREATE TABLE parcels (
    id TEXT PRIMARY KEY NOT NULL,
    ku_code INTEGER NOT NULL REFERENCES cadastral_territories(code),
    base_number INTEGER NOT NULL,
    sub_number INTEGER,
    area INTEGER NOT NULL CHECK (area >= 0),
    land_type INTEGER NOT NULL,
    numbering_type INTEGER NOT NULL,
    land_use INTEGER,
    protections TEXT NOT NULL DEFAULT '[]',
    longitude REAL,
    latitude REAL
);

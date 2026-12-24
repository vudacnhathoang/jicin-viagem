CREATE TABLE municipalities (
    code INTEGER PRIMARY KEY,
    name TEXT NOT NULL
);

CREATE TABLE cadastral_territories (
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
    longitude REAL CHECK (longitude BETWEEN -180 AND 180),
    latitude REAL CHECK (latitude BETWEEN -90 AND 90)
);

CREATE INDEX parcels_by_number ON parcels (base_number, sub_number, ku_code);
CREATE INDEX parcels_by_territory ON parcels (ku_code, area DESC, id);
CREATE INDEX parcels_by_land_type ON parcels (land_type, area DESC, id);
CREATE INDEX parcels_by_area ON parcels (area DESC, id);

-- Summary and code lists are computed once when building the snapshot.
CREATE TABLE metadata (
    name TEXT PRIMARY KEY NOT NULL,
    value TEXT NOT NULL
);

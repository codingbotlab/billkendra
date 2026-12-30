using Microsoft.Data.Sqlite;

namespace BillKendra.Desktop.Data;

internal static class Database
{
    private static readonly string DataDirectory = Path.Combine(
        Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData),
        "BillKendra", "Desktop");

    private static readonly string DatabasePath = Path.Combine(DataDirectory, "billkendra.db");

    public static string ConnectionString => new SqliteConnectionStringBuilder
    {
        DataSource = DatabasePath,
        ForeignKeys = true,
        Mode = SqliteOpenMode.ReadWriteCreate
    }.ToString();

    public static void Initialize()
    {
        Directory.CreateDirectory(DataDirectory);

        using var connection = new SqliteConnection(ConnectionString);
        connection.Open();

        using var command = connection.CreateCommand();
        command.CommandText = """
            PRAGMA journal_mode = WAL;
            PRAGMA foreign_keys = ON;

            CREATE TABLE IF NOT EXISTS products (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                sku TEXT NOT NULL DEFAULT '',
                barcode TEXT NOT NULL DEFAULT '',
                name TEXT NOT NULL,
                unit TEXT NOT NULL DEFAULT 'Pcs',
                purchase_price REAL NOT NULL DEFAULT 0,
                sale_price REAL NOT NULL DEFAULT 0,
                mrp REAL NOT NULL DEFAULT 0,
                gst_rate REAL NOT NULL DEFAULT 0,
                stock REAL NOT NULL DEFAULT 0,
                is_active INTEGER NOT NULL DEFAULT 1,
                created_utc TEXT NOT NULL,
                updated_utc TEXT NOT NULL
            );

            CREATE UNIQUE INDEX IF NOT EXISTS ux_products_sku
                ON products(sku) WHERE sku <> '';
            CREATE UNIQUE INDEX IF NOT EXISTS ux_products_barcode
                ON products(barcode) WHERE barcode <> '';

            CREATE TABLE IF NOT EXISTS sync_outbox (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                entity_type TEXT NOT NULL,
                entity_id TEXT NOT NULL,
                operation TEXT NOT NULL,
                payload_json TEXT NOT NULL,
                created_utc TEXT NOT NULL,
                synced_utc TEXT NULL,
                retry_count INTEGER NOT NULL DEFAULT 0,
                last_error TEXT NULL
            );

            CREATE INDEX IF NOT EXISTS ix_sync_outbox_pending
                ON sync_outbox(synced_utc, id);
            """;
        command.ExecuteNonQuery();
    }

    public static SqliteConnection OpenConnection()
    {
        var connection = new SqliteConnection(ConnectionString);
        connection.Open();
        return connection;
    }
}

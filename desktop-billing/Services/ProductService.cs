using System.Text.Json;
using BillKendra.Desktop.Data;
using Microsoft.Data.Sqlite;

namespace BillKendra.Desktop.Services;

public sealed record Product(
    long Id, string Sku, string Barcode, string Name, string Unit,
    decimal PurchasePrice, decimal SalePrice, decimal Mrp, decimal GstRate, decimal Stock);

public sealed class ProductService
{
    public List<Product> Search(string searchText = "")
    {
        using var connection = Database.OpenConnection();
        using var command = connection.CreateCommand();
        command.CommandText = """
            SELECT id, sku, barcode, name, unit, purchase_price, sale_price, mrp, gst_rate, stock
            FROM products
            WHERE is_active = 1
              AND (@q = '' OR name LIKE @like OR sku LIKE @like OR barcode LIKE @like)
            ORDER BY name COLLATE NOCASE;
            """;
        command.Parameters.AddWithValue("@q", searchText.Trim());
        command.Parameters.AddWithValue("@like", $"%{searchText.Trim()}%");

        using var reader = command.ExecuteReader();
        var products = new List<Product>();
        while (reader.Read())
        {
            products.Add(new Product(
                reader.GetInt64(0), reader.GetString(1), reader.GetString(2),
                reader.GetString(3), reader.GetString(4),
                Convert.ToDecimal(reader.GetDouble(5)), Convert.ToDecimal(reader.GetDouble(6)),
                Convert.ToDecimal(reader.GetDouble(7)), Convert.ToDecimal(reader.GetDouble(8)),
                Convert.ToDecimal(reader.GetDouble(9))));
        }
        return products;
    }

    public void Add(Product product)
    {
        var now = DateTime.UtcNow.ToString("O");
        using var connection = Database.OpenConnection();
        using var transaction = connection.BeginTransaction();

        using var command = connection.CreateCommand();
        command.Transaction = transaction;
        command.CommandText = """
            INSERT INTO products
                (sku, barcode, name, unit, purchase_price, sale_price, mrp, gst_rate, stock, created_utc, updated_utc)
            VALUES
                (@sku, @barcode, @name, @unit, @purchase, @sale, @mrp, @gst, @stock, @now, @now);
            SELECT last_insert_rowid();
            """;
        command.Parameters.AddWithValue("@sku", product.Sku.Trim());
        command.Parameters.AddWithValue("@barcode", product.Barcode.Trim());
        command.Parameters.AddWithValue("@name", product.Name.Trim());
        command.Parameters.AddWithValue("@unit", product.Unit.Trim());
        command.Parameters.AddWithValue("@purchase", (double)product.PurchasePrice);
        command.Parameters.AddWithValue("@sale", (double)product.SalePrice);
        command.Parameters.AddWithValue("@mrp", (double)product.Mrp);
        command.Parameters.AddWithValue("@gst", (double)product.GstRate);
        command.Parameters.AddWithValue("@stock", (double)product.Stock);
        command.Parameters.AddWithValue("@now", now);

        var id = Convert.ToInt64(command.ExecuteScalar());
        using var outbox = connection.CreateCommand();
        outbox.Transaction = transaction;
        outbox.CommandText = """
            INSERT INTO sync_outbox (entity_type, entity_id, operation, payload_json, created_utc)
            VALUES ('product', @id, 'upsert', @payload, @now);
            """;
        outbox.Parameters.AddWithValue("@id", id.ToString());
        outbox.Parameters.AddWithValue("@payload", JsonSerializer.Serialize(product with { Id = id }));
        outbox.Parameters.AddWithValue("@now", now);
        outbox.ExecuteNonQuery();

        transaction.Commit();
    }
}

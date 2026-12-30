using BillKendra.Desktop.Services;

namespace BillKendra.Desktop.UI;

public sealed class MainForm : Form
{
    private readonly ProductService _products = new();
    private readonly Panel _content = new();
    private readonly Label _pageTitle = new();
    private readonly DataGridView _grid = new();
    private readonly TextBox _search = new();

    public MainForm()
    {
        Text = "BillKendra Desktop";
        StartPosition = FormStartPosition.CenterScreen;
        MinimumSize = new Size(1050, 680);
        Size = new Size(1250, 780);
        BackColor = Color.FromArgb(245, 247, 250);
        Font = new Font("Segoe UI", 10F);

        var sidebar = new Panel { Dock = DockStyle.Left, Width = 220, BackColor = Color.FromArgb(24, 39, 61) };
        var brand = new Label
        {
            Text = "BillKendra",
            ForeColor = Color.White,
            Font = new Font("Segoe UI", 19F, FontStyle.Bold),
            Location = new Point(20, 24),
            AutoSize = true
        };
        sidebar.Controls.Add(brand);

        var menuItems = new[] { "Dashboard", "Products", "Sales / POS", "Purchases", "Customers", "Suppliers", "Inventory", "Reports", "Settings" };
        for (var i = 0; i < menuItems.Length; i++)
        {
            var item = menuItems[i];
            var button = new Button
            {
                Text = item,
                Tag = item,
                TextAlign = ContentAlignment.MiddleLeft,
                FlatStyle = FlatStyle.Flat,
                ForeColor = Color.FromArgb(230, 236, 245),
                BackColor = Color.Transparent,
                FlatAppearance = { BorderSize = 0, MouseOverBackColor = Color.FromArgb(43, 63, 91) },
                Location = new Point(12, 88 + i * 48),
                Size = new Size(196, 42),
                Cursor = Cursors.Hand
            };
            button.Click += (_, _) => Navigate((string)button.Tag!);
            sidebar.Controls.Add(button);
        }

        var topbar = new Panel { Dock = DockStyle.Top, Height = 64, BackColor = Color.White };
        _pageTitle.Text = "Dashboard";
        _pageTitle.Font = new Font("Segoe UI", 17F, FontStyle.Bold);
        _pageTitle.ForeColor = Color.FromArgb(32, 48, 69);
        _pageTitle.Location = new Point(24, 15);
        _pageTitle.AutoSize = true;
        topbar.Controls.Add(_pageTitle);

        _content.Dock = DockStyle.Fill;
        Controls.Add(_content);
        Controls.Add(topbar);
        Controls.Add(sidebar);

        Navigate("Dashboard");
    }

    private void Navigate(string page)
    {
        _pageTitle.Text = page;
        _content.Controls.Clear();

        if (page == "Products")
        {
            ShowProducts();
            return;
        }

        var message = page == "Dashboard"
            ? "Your offline-first business workspace is ready. Start by adding products."
            : $"{page} module is planned for the next development milestone.";
        var label = new Label
        {
            Text = message,
            ForeColor = Color.FromArgb(85, 99, 116),
            Font = new Font("Segoe UI", 12F),
            AutoSize = true,
            Location = new Point(28, 30)
        };
        _content.Controls.Add(label);

        if (page == "Dashboard")
        {
            var cards = new[] { ("Products", _products.Search().Count.ToString()), ("Pending Sync", "0"), ("Today's Sales", "₹0"), ("Stock Alerts", "0") };
            for (var i = 0; i < cards.Length; i++)
            {
                var card = new Panel
                {
                    BackColor = Color.White,
                    Location = new Point(28 + i * 220, 100),
                    Size = new Size(200, 112),
                    BorderStyle = BorderStyle.FixedSingle
                };
                card.Controls.Add(new Label { Text = cards[i].Item1, Location = new Point(14, 15), AutoSize = true, ForeColor = Color.Gray });
                card.Controls.Add(new Label { Text = cards[i].Item2, Location = new Point(14, 48), AutoSize = true, Font = new Font("Segoe UI", 22F, FontStyle.Bold), ForeColor = Color.FromArgb(24, 39, 61) });
                _content.Controls.Add(card);
            }
        }
    }

    private void ShowProducts()
    {
        var toolbar = new Panel { Dock = DockStyle.Top, Height = 62 };
        _search.Width = 300;
        _search.Location = new Point(24, 14);
        _search.PlaceholderText = "Search product, SKU or barcode...";
        _search.TextChanged += (_, _) => RefreshProducts();
        var add = new Button { Text = "+ Add Product", Location = new Point(340, 11), Size = new Size(140, 36), BackColor = Color.FromArgb(25, 116, 83), ForeColor = Color.White, FlatStyle = FlatStyle.Flat };
        add.Click += (_, _) => AddProduct();
        toolbar.Controls.Add(_search);
        toolbar.Controls.Add(add);

        _grid.Dock = DockStyle.Fill;
        _grid.ReadOnly = true;
        _grid.AllowUserToAddRows = false;
        _grid.AutoSizeColumnsMode = DataGridViewAutoSizeColumnsMode.Fill;
        _grid.BackgroundColor = Color.White;
        _grid.BorderStyle = BorderStyle.None;
        _grid.RowHeadersVisible = false;
        _grid.SelectionMode = DataGridViewSelectionMode.FullRowSelect;
        _grid.DataSource = null;

        _content.Controls.Add(_grid);
        _content.Controls.Add(toolbar);
        RefreshProducts();
    }

    private void RefreshProducts()
    {
        if (_grid.IsDisposed) return;
        _grid.DataSource = _products.Search(_search.Text)
            .Select(p => new
            {
                p.Id, p.Sku, p.Barcode, p.Name, p.Unit,
                Purchase = p.PurchasePrice, Sale = p.SalePrice,
                p.Mrp, GST = p.GstRate, p.Stock
            }).ToList();
    }

    private void AddProduct()
    {
        using var dialog = new ProductDialog();
        if (dialog.ShowDialog(this) != DialogResult.OK || dialog.Product is null) return;

        try
        {
            _products.Add(dialog.Product);
            RefreshProducts();
        }
        catch (Exception ex)
        {
            MessageBox.Show(this, ex.Message, "Could not save product", MessageBoxButtons.OK, MessageBoxIcon.Error);
        }
    }
}

internal sealed class ProductDialog : Form
{
    private readonly Dictionary<string, TextBox> _fields = new();
    public Product? Product { get; private set; }

    public ProductDialog()
    {
        Text = "Add Product";
        StartPosition = FormStartPosition.CenterParent;
        FormBorderStyle = FormBorderStyle.FixedDialog;
        MaximizeBox = false;
        MinimizeBox = false;
        Size = new Size(480, 560);
        Font = new Font("Segoe UI", 9.5F);

        var labels = new[] { "Product Name", "SKU", "Barcode", "Unit", "Purchase Price", "Sale Price", "MRP", "GST %", "Opening Stock" };
        for (var i = 0; i < labels.Length; i++)
        {
            var label = labels[i];
            Controls.Add(new Label { Text = label, Location = new Point(24, 20 + i * 48), AutoSize = true });
            var box = new TextBox { Location = new Point(175, 16 + i * 48), Width = 250 };
            _fields[label] = box;
            Controls.Add(box);
        }
        _fields["Unit"].Text = "Pcs";

        var save = new Button { Text = "Save Product", Location = new Point(175, 455), Size = new Size(130, 36), DialogResult = DialogResult.None };
        save.Click += (_, _) => SaveProduct();
        Controls.Add(save);
        AcceptButton = save;
    }

    private void SaveProduct()
    {
        if (string.IsNullOrWhiteSpace(_fields["Product Name"].Text))
        {
            MessageBox.Show(this, "Product Name is required.");
            return;
        }

        decimal Read(string key) => decimal.TryParse(_fields[key].Text, out var value) ? value : 0;
        Product = new Product(
            0, _fields["SKU"].Text, _fields["Barcode"].Text,
            _fields["Product Name"].Text, string.IsNullOrWhiteSpace(_fields["Unit"].Text) ? "Pcs" : _fields["Unit"].Text,
            Read("Purchase Price"), Read("Sale Price"), Read("MRP"), Read("GST %"), Read("Opening Stock"));
        DialogResult = DialogResult.OK;
        Close();
    }
}

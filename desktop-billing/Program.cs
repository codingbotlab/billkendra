using BillKendra.Desktop.Data;
using BillKendra.Desktop.UI;

namespace BillKendra.Desktop;

internal static class Program
{
    [STAThread]
    private static void Main()
    {
        ApplicationConfiguration.Initialize();
        Database.Initialize();
        Application.Run(new MainForm());
    }
}

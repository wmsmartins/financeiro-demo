param([string[]]$Arquivos)
# Abre CSVs (dados fictícios) no Excel via COM, sem interface, e relata fórmulas e valores. Não salva nada.
$xl = New-Object -ComObject Excel.Application
$xl.Visible = $false
$xl.DisplayAlerts = $false
try {
  "Excel " + $xl.Version + " | separador de lista do sistema: " + (Get-Culture).TextInfo.ListSeparator
  foreach ($a in $Arquivos) {
    # Abertura padrão (usa o separador de lista do Windows, como o duplo clique).
    # Uso: powershell -File t7_excel_csv.ps1 -Arquivos C:\caminho\arquivo.csv  (um arquivo por chamada)
    $wb = $xl.Workbooks.Open($a)
    $ws = $wb.Worksheets.Item(1)
    $ur = $ws.UsedRange
    $form = @()
    foreach ($c in $ur.Cells) { if ($c.HasFormula) { $form += ($c.Address(0,0) + "=" + $c.Formula) } }
    "== " + [IO.Path]::GetFileName($a) + ": linhas " + $ur.Rows.Count + ", colunas " + $ur.Columns.Count + ", células com fórmula: " + ($form -join "; ")
    "cabeçalho: " + (($ws.Range("A1:F1").Value2) -join " | ")
    $soma = 0.0
    for ($i = 2; $i -le $ur.Rows.Count; $i++) {
      $d = [string]$ws.Cells.Item($i, 4).Value2
      $t = $ws.Cells.Item($i, 4).Text
      if ($d -match "^[\s ']*[=+\-@]" -or $d -match "via banco|CMD") { "  linha ${i}: Descrição valor='" + $d + "' exibido='" + $t + "'" }
      $v = $ws.Cells.Item($i, 6).Value2
      if ($v -is [double]) { $soma += $v }
    }
    $c3 = $ws.Cells.Item(2,1)
    "  A2 tipo: " + $c3.Value2.GetType().Name + " exibido '" + $c3.Text + "'; E2 tipo: " + $ws.Cells.Item(2,5).Value2.GetType().Name + "; soma col F: " + [math]::Round($soma, 2)
    $wb.Close($false)
  }
} finally {
  $xl.Quit()
  [void][Runtime.InteropServices.Marshal]::ReleaseComObject($xl)
}

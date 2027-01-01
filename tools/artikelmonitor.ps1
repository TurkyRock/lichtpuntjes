param(
    [string]$Config = (Join-Path $PSScriptRoot '..\..\laptop-worker\worker.json'),
    [int]$Artikel = 0,
    [switch]$Eenmalig
)

$ErrorActionPreference = 'Stop'
$settings = Get-Content -LiteralPath $Config -Raw | ConvertFrom-Json
$server = [uri]$settings.server_url
if (!$server.IsAbsoluteUri -or $server.Scheme -ne 'https' -or
    $server.UserInfo -or $server.Query -or $server.Fragment -or !$settings.local_ai_token) {
    throw 'Controleer het HTTPS-adres en de lokale AI-sleutel in worker.json.'
}
$endpoint = $server.AbsoluteUri.TrimEnd('/') + '/api/local-ai/health'
$headers = @{ Authorization = 'Bearer ' + $settings.local_ai_token }
$body = if ($Artikel -gt 0) { @{ article_id = $Artikel } | ConvertTo-Json -Compress } else { '{}' }
$steps = @(
    'Bron en geschiktheid | De bron en het positieve nieuwsfeit worden beoordeeld.',
    'Uitwerking | Het artikel wordt geschreven en vertaald in het Nederlands en Engels.',
    'Eindcontrole | De tekst wordt gecontroleerd op taal, uitleg en brongetrouwheid.',
    'Illustratie | ComfyUI maakt het beeld, waarna het wordt gecontroleerd en gekoppeld.',
    'Publicatieplanning | Het artikel wacht op een vrij publicatieslot.',
    'Publicatie | Het artikel verschijnt op de website.'
)

do {
    try {
        $pipeline = (Invoke-RestMethod -Uri $endpoint -Method Post -Headers $headers `
            -ContentType 'application/json' -Body $body -MaximumRedirection 0 -TimeoutSec 12).pipeline
        if ($null -eq $pipeline) { throw 'Geen artikelstatus ontvangen.' }
    } catch {
        Write-Warning 'De artikelstatus kon niet worden opgehaald. Controleer de website en worker.json.'
        if ($Eenmalig) { exit 1 }
        Start-Sleep -Seconds 15
        continue
    }

    if (!$Eenmalig) { Clear-Host }
    Write-Host ('Artikelmonitor | ' + (Get-Date -Format 'dd-MM HH:mm:ss') + ' | Ctrl+C om te stoppen')
    if ($pipeline.stock) {
        Write-Host ('Inhoudelijk geschikt vandaag: {0}/{1}' -f $pipeline.stock.suitable_today,$pipeline.stock.suitable_target)
    }
    foreach ($alert in $pipeline.alerts) {
        if ($alert -like '*tussenteksten*') { Write-Host $alert -ForegroundColor Yellow }
    }
    $articles = @($pipeline.news_articles | Where-Object { ($Artikel -and $_.id -eq $Artikel) -or (!$Artikel -and $_.status -ne 'hidden') })
    if (!$articles.Count) { Write-Host 'Geen passend artikel in het recente serveroverzicht.' }
    foreach ($item in $articles) {
        Write-Host ''
        Write-Host ('Artikel #{0}  {1}  {2}' -f $item.id,$item.title,$item.category)
        $current = [int]$item.step
        $label = $item.step_label
        if ($current -eq 1 -and $item.first_approved) {
            $current = 2
            $label = 'Inhoudelijk goedgekeurd, wacht op uitwerking'
        }
        $failed = 0
        if ($item.status -ne 'hidden' -and !$current) {
            $failed = if ($item.first_approved) { 2 } else { 1 }
            $current = $failed
        } elseif ($current -eq 2 -and $item.status -eq 'error') {
            $failed = 2
        } elseif ($current -eq 4 -and $item.image_status -in @('rejected','failed')) {
            $failed = 4
        }

        if ($item.status -eq 'hidden') {
            Write-Host '  Artikel verborgen'
            continue
        }
        for ($step = 1; $step -le [Math]::Min($current, $steps.Count); $step++) {
            $status = $label
            if ($step -eq $failed) {
                $status = 'Niet geslaagd'
            } elseif ($step -lt $current -or ($step -eq 6 -and $item.status -eq 'published')) {
                $status = 'Geslaagd volgens de huidige artikelstatus'
            }
            Write-Host ('  {0}/6 {1}' -f $step,$steps[$step - 1])
            Write-Host ('      {0}' -f $status)
            if ($step -eq $current) {
                $reason = if ($step -eq 4 -and $item.image_reason) { $item.image_reason } else { $item.reason }
                if ($reason) { Write-Host ('      Reden: {0}' -f $reason) }
                elseif ($step -eq 2 -and $item.first_approved) { Write-Host '      De server geeft nog geen concrete foutreden door.' }
            }
        }
    }
    if (!$Eenmalig) { Start-Sleep -Seconds 15 }
} while (!$Eenmalig)

[CmdletBinding()]
param(
    [string] $KubeconformImage = 'ghcr.io/yannh/kubeconform:v0.7.0'
)

$ErrorActionPreference = 'Stop'
$workspaceRoot = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$kustomizations = [ordered]@{
    local      = Join-Path $workspaceRoot 'deploy\kubernetes'
    production = Join-Path $workspaceRoot 'deploy\kubernetes\overlays\production'
}

foreach ($target in $kustomizations.GetEnumerator()) {
    Write-Host "Rendering the MiRa $($target.Key) Kubernetes bundle with kubectl kustomize..."
    $rendered = & kubectl kustomize $target.Value
    if ($LASTEXITCODE -ne 0) {
        throw "kubectl kustomize failed for the $($target.Key) target."
    }

    Write-Host "Validating the $($target.Key) resources with $KubeconformImage..."
    $rendered | & docker run --rm -i $KubeconformImage `
        -strict `
        -summary `
        -ignore-missing-schemas `
        -schema-location default `
        -schema-location 'https://raw.githubusercontent.com/datreeio/CRDs-catalog/main/{{.Group}}/{{.ResourceKind}}_{{.ResourceAPIVersion}}.json' `
        -

    if ($LASTEXITCODE -ne 0) {
        throw "Kubeconform rejected the $($target.Key) Kubernetes bundle."
    }
}

Write-Host 'All Kubernetes renders and schema validations passed.'

<#
.SYNOPSIS
  Manda al gestor los datos de este ordenador: marca, modelo, número de serie, sistema, memoria y disco.

.DESCRIPTION
  Pensado para una tarea programada diaria. Funciona con el PowerShell que ya trae Windows (5.1).
  Solo lee datos del equipo. No toca nada y no manda archivos ni información de las personas.

.EXAMPLE
  .\Inventario.ps1 -Servidor https://gestor.miempresa.es -Clave 0123abcd...

.EXAMPLE
  .\Inventario.ps1 -SoloMostrar
#>
[CmdletBinding(DefaultParameterSetName = 'Enviar')]
param(
    [Parameter(Mandatory, ParameterSetName = 'Enviar')]
    [ValidatePattern('^https?://')]
    [string] $Servidor,

    [Parameter(Mandatory, ParameterSetName = 'Enviar')]
    [string] $Clave,

    [Parameter(Mandatory, ParameterSetName = 'Mostrar')]
    [switch] $SoloMostrar
)

$ErrorActionPreference = 'Stop'

$equipo = Get-CimInstance Win32_ComputerSystem
$sistema = Get-CimInstance Win32_OperatingSystem
$bios = Get-CimInstance Win32_BIOS
$procesador = Get-CimInstance Win32_Processor | Select-Object -First 1
$chasis = (Get-CimInstance Win32_SystemEnclosure).ChassisTypes | Select-Object -First 1
$disco = Get-CimInstance Win32_LogicalDisk -Filter "DeviceID = '$env:SystemDrive'"

# ProductType: 1 es un puesto de trabajo. 2 y 3 son servidores.
# ChassisTypes: los códigos de portátil, tableta y convertible.
$tipo = if ($sistema.ProductType -ne 1) { 'server' }
elseif ($chasis -in 8, 9, 10, 11, 12, 14, 30, 31, 32) { 'laptop' }
else { 'desktop' }

$datos = [ordered]@{
    tipo       = $tipo
    marca      = $equipo.Manufacturer
    modelo     = $equipo.Model
    serie      = $bios.SerialNumber
    nombre     = $env:COMPUTERNAME
    sistema    = "$($sistema.Caption) $($sistema.Version)"
    procesador = $procesador.Name
    ram_gb     = [math]::Round($equipo.TotalPhysicalMemory / 1GB, 1)
    disco_gb   = [math]::Round($disco.Size / 1GB)
}
$json = $datos | ConvertTo-Json

if ($SoloMostrar) {
    $json
    return
}

$peticion = @{
    Uri         = "$($Servidor.TrimEnd('/'))/api/inventario"
    Method      = 'Post'
    Headers     = @{ Authorization = "Bearer $Clave" }
    ContentType = 'application/json; charset=utf-8'
    # En PowerShell 5.1, mandar el texto directamente estropea las tildes. En bytes, no.
    Body        = [System.Text.Encoding]::UTF8.GetBytes($json)
}
$respuesta = Invoke-RestMethod @peticion
Write-Output "Inventario enviado. Equipo número $($respuesta.equipo)."

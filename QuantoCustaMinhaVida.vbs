Option Explicit

Dim shell, fso, projectDir, scriptPath, command
Set shell = CreateObject("WScript.Shell")
Set fso = CreateObject("Scripting.FileSystemObject")

projectDir = fso.GetParentFolderName(WScript.ScriptFullName)
scriptPath = fso.BuildPath(projectDir, "scripts\desktop\launch.ps1")

If Not fso.FileExists(scriptPath) Then
    MsgBox "Launcher script not found: " & scriptPath, 16, "QuantoCustaMinhaVida"
    WScript.Quit 1
End If

command = "powershell.exe -NoProfile -NonInteractive -WindowStyle Hidden -ExecutionPolicy Bypass -File """ & scriptPath & """"
shell.Run command, 0, False

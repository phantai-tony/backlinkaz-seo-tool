' BacklinkAZ: chay may quet o nha ngam, khong hien cua so
Set fso = CreateObject("Scripting.FileSystemObject")
dir = fso.GetParentFolderName(WScript.ScriptFullName)
CreateObject("WScript.Shell").Run "node """ & dir & "\bz-agent.mjs""", 0, False

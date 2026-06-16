// This file was created by MkExe ver. 1.0.15.83 at [2026-06-14 15:30:42]

#include "cMain.h"
#include <iostream>
using std::cout;
using std::endl;

#include "fString.h"
#include "tFile.h"
#include "fBase64.h"
//#include "tCrc64.h"
//#include "fRand.h"
#include "cHash.h"


#ifndef __CYGWIN__
#ifdef __GNUG__

#define EXE_NAME uhash

extern char _binary_uhash_rc_start[];
extern char _binary_uhash_rc_end[];

const char* getRCStart() { return _binary_uhash_rc_start; }
const char* getRCEnd() { return _binary_uhash_rc_end; }

#endif // __GNUG__
#endif // !__CYGWIN__


static void About()
{
	cout << "";    // some description
	//cout << endl << endl;
	cout << "Call :  " << config.getname() << " [key [...]] ..." << endl << endl;
	cout << "Keys :  " << endl;
	cout << "  -?              - this info" << endl;
	cout << "  --cfg:CfgName   - use config file 'CfgName' (default '" << config.getname("cfg") << "')" << endl;
	cout << endl;
	exit(0);
}// About


int Main()
{
//	cout << "uhash.  ver " << GetVer() << "   (c) Gerasim#  [" 
//	     << GetVer("Date") << " " << GetVer("Time") << "]" << endl << endl;
	if ( config.getBool("option", "?", false) )  About(); 

	string txt; // = config.get("cmdline", "1");
	string txtf = config.get("option", "f");
	if ( !txtf.empty() ){
		// txt из файла -f:...  Файл в приоритете
		string txt2 = trim(tFILE::LoadFile(txtf));
		txt = txt2;
	}else{
		txt = config.get("cmdline", "1");
	}
	if ( txt.empty() )  About();
	// txt -- пароль

	// <--- Your code
	string ss = config.get("option", "s");
	if ( ss.empty() )  About();
	// ss -- salt для шифрования

	// to crypt:
	//  txt + "\0" дополняем до n * tCrc64::size(), но не меньше чем 2 * tCrc64::size()
	//  создаём буфер txt + "\0" + rnd
	//  шифруем xor с cHash, потом base64

//	cout << "salt: ***\n"; // << ss << "\n";
	cHash cc(ss);
	//cout << "xx: [" << str2hex(cc.xx) << "]\n";

//	cout << "[" << txt << "]\n";
//	string out = str2hex(cc.hash(txt));
//	cout << "out: [" << out << "]\n";

	cc.reset();
//	cout << "xx: [" << str2hex(cc.xx) << "]\n";
	string ini = cc.unhash(txt);
//	cout << "ini: [" << ini << "]\n";
	cout << ini << endl;
	
	return 0;
}// Main

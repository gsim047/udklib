#include "cHash.h"
#include "fRand.h"
#include "tSHA512.h"
#include <string.h>


string cHash::hash(const string &s)
{
	int hsz = xx.size(); //tSHA512 t1;
	if ( hsz <= 0 )
		return s;

	int sz = s.size() + 1;
	int n = sz / hsz;
	if ( sz % hsz > 0 )
		n++;
	sz = n * hsz;
	char *buf = new char[sz+1];
	memset(buf, 0, sz+1);
	{
		string tmp = GenRandStr(sz);
		memmove(buf, tmp.c_str(), sz);
	}
	memmove(buf, s.c_str(), s.size()+1);

	{
	//	string q(buf, sz);
	//	printf("h1: [%s]\n", str2hex(q).c_str());
	}

	const char *yy = (const char *)xx.c_str();
	for ( int i = 0; i < sz; i++ ){
		buf[i] ^= yy[idx];
		idx++;
		if ( idx > xx.size() )
			idx = 0;
	}
	
	{
	//	string q(buf, sz);
	//	printf("h2: [%s]\n", str2hex(q).c_str());
	}

	string ret = string(buf, sz); 
	delete [] buf;
	return ret;
}// cHash::hash


string cHash::unhash(const string &s)
{
	int hsz = xx.size(); //tSHA512 t1;
	if ( hsz <= 0 )
		return s;
	if ( s.size() % hsz != 0 )
		return s;

	string str = hex2str(s); // "417A3031" --> "Az01"
	int sz = str.size();
	char *buf = new char[sz+1];
	memset(buf, 0, sz+1);
	memmove(buf, str.c_str(), sz);

	{
	//	string q(buf, sz);
	//	printf("u1: [%s]\n", str2hex(q).c_str());
	}

	const char *yy = (const char *)xx.c_str();
	for ( int i = 0; i < sz; i++ ){
		buf[i] ^= yy[idx];
		idx++;
		if ( idx > xx.size() )
			idx = 0;
	}
	
	{
	//	string q(buf, sz);
	//	printf("u2: [%s]\n", str2hex(q).c_str());
	}

	string ret = string(buf); 
	delete [] buf;
	return ret;
}// cHash::unhash


void cHash::init(const void *ptr, int size)
{
	xx = "";
	idx = 0;
	if ( ptr != NULL && size > 0 ){
		tSHA512 sha((const char *)ptr, size);
		//cout << "[" << str2hex(sha.hash()) << "]\n";
		xx = sha.hash();
	}
}// cHash::init

